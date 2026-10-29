<?php

namespace App\Http\Controllers\Api\V1\Vr;

use App\Http\Controllers\Controller;
use App\Models\Scene;
use App\Models\TrainingModule;
use App\Models\VrSession;
use App\Models\VrStepCompletion;
use App\Services\LearningReadinessService;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Services\VrSessionIntegrityService;

/**
 * WebxrSessionController - Handles WebXR-specific session lifecycle.
 * WebXR sessions use Sanctum bearer token (user auth), no device token needed.
 */
class WebxrSessionController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly LearningReadinessService $learningReadiness,
        private readonly VrSessionIntegrityService $integrity,
        private readonly \App\Services\VrSessionStartService $sessionStart)
    {
    }

    /**
     * Start a WebXR session for a scene.
     * POST /api/v1/vr/webxr/sessions/start
     */
    public function start(Request $request)
    {
        $request->validate([
            'scene_slug' => 'required|string|exists:scenes,slug',
            'device_info' => 'nullable|array',
            'replace_session_id' => 'nullable|integer|min:1',
        ]);

        $user = $request->user();
        $scene = Scene::where('slug', $request->scene_slug)->active()->firstOrFail();
        $session = $this->sessionStart->start($user, $scene, null, $request->input('replace_session_id'), $request->device_info ?? []);

        // Repeat START must describe this session's frozen rule, not newer flags.
        // Display-only text remains live; it is not a scoring/completion authority.
        $liveSteps = $scene->steps->keyBy('id');
        $steps = collect($session->completion_rule_snapshot['steps'])->map(fn($rule) => [
            'id' => $rule['id'], 'slug' => $rule['slug'],
            'title' => $liveSteps->get($rule['id'])?->title,
            'order' => $liveSteps->get($rule['id'])?->order_index,
            'is_required' => $rule['is_required'],
            'max_score' => $liveSteps->get($rule['id'])?->max_score,
        ]);

        return $this->successResponse([
            'session_id' => $session->id,
            'session_status' => $session->session_status,
            'scene' => [
                'slug' => $scene->slug,
                'title' => $scene->title,
            ],
            'steps' => $steps,
            'completed_steps' => $this->integrity->acceptedEvidence($session, $scene)->pluck('slug')->all(),
            'resumable' => true,
            'completion_rule' => $session->completion_rule_snapshot,
            'started_at' => $session->started_at->toDateTimeString(),
        ], 'WebXR session ready.', $session->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Record a telemetry event.
     * POST /api/v1/vr/webxr/sessions/{session}/events
     */
    public function storeEvent(Request $request, VrSession $session)
    {
        $request->validate([
            'event_type' => 'required|string|max:100',
            'event_category' => 'nullable|string|in:telemetry,step_complete,mistake,score,system',
            'timestamp' => 'required|date',
            'payload' => 'nullable|array',
        ]);

        // Verify ownership
        if ($session->user_id !== $request->user()->id) {
            return $this->errorResponse('Unauthorized.', 403);
        }

        if (!in_array($session->session_status, ['starting', 'playing'])) {
            return $this->errorResponse('Session is not active.', 422);
        }

        return $this->integrity->write($session, $request->user()->id, null, function ($session, $scene) use ($request) {
            $this->integrity->assertStep($scene, $request->input('payload.step_slug'));
            $event = $session->events()->create([
                'user_id' => $session->user_id,
                'training_module_id' => $session->training_module_id,
                'device_id' => null,
                'event_type' => $request->event_type,
                'event_category' => $request->event_category ?? 'telemetry',
                'event_timestamp' => $request->timestamp,
                'event_payload' => $request->payload,
            ]);

            // Update last activity
            $session->update(['last_activity_at' => Carbon::now()]);

            return $this->successResponse([
                'event_id' => $event->id,
                'event_type' => $event->event_type,
            ], 'Event recorded.', 201);
        });
    }

    /**
     * Record a step completion.
     * POST /api/v1/vr/webxr/sessions/{session}/step-complete
     */
    public function stepComplete(Request $request, VrSession $session)
    {
        $input = $request->validate([
            'step_slug' => 'required|string|max:100',
            'score' => 'nullable|numeric|min:0|max:100',
            'time_seconds' => 'required|integer|min:0',
            'mistakes_count' => 'nullable|integer|min:0',
            'metadata' => 'nullable|array',
        ]);
        return $this->successResponse(
            $this->integrity->step($session, $request->user()->id, null, $input), 'Step evidence accepted.', 201
        );
    }

    /**
     * Record a mistake event.
     * POST /api/v1/vr/webxr/sessions/{session}/mistakes
     */
    public function storeMistake(Request $request, VrSession $session)
    {
        $request->validate([
            'mistake_type' => 'required|string|max:100',
            'step_slug' => 'nullable|string|max:100',
            'timestamp' => 'required|date',
            'description' => 'nullable|string|max:500',
            'severity' => 'nullable|string|in:info,warning,critical',
            'penalty_points' => 'nullable|integer|min:0',
        ]);

        if ($session->user_id !== $request->user()->id) {
            return $this->errorResponse('Unauthorized.', 403);
        }

        return $this->integrity->write($session, $request->user()->id, null, function ($session, $scene) use ($request) {
            $this->integrity->assertStep($scene, $request->step_slug);
            $event = $session->events()->create([
                'user_id' => $session->user_id,
                'training_module_id' => $session->training_module_id,
                'device_id' => null,
                'event_type' => $request->mistake_type,
                'event_category' => 'mistake',
                'event_timestamp' => $request->timestamp,
                'event_payload' => [
                    'step_slug' => $request->step_slug,
                    'description' => $request->description,
                    'severity' => $request->severity ?? 'warning',
                    'penalty_points' => $request->penalty_points ?? 0,
                ],
            ]);

            // Count total mistakes in this session
            $totalMistakes = $session->events()
                ->where('event_category', 'mistake')
                ->count();

            $totalPenalty = $session->events()
                ->where('event_category', 'mistake')
                ->get()
                ->sum(fn($e) => $e->event_payload['penalty_points'] ?? 0);

            $session->update([
                'total_mistakes' => $totalMistakes,
                'last_activity_at' => Carbon::now(),
            ]);

            return $this->successResponse([
                'event_id' => $event->id,
                'mistake_type' => $request->mistake_type,
                'total_mistakes' => $totalMistakes,
                'total_penalty' => $totalPenalty,
                'penalty_provenance' => 'client_telemetry',
            ], 'Mistake recorded.', 201);
        });
    }

    /**
     * Finish a WebXR session.
     * POST /api/v1/vr/webxr/sessions/{session}/finish
     */
    public function finish(Request $request, VrSession $session)
    {
        $telemetry = $request->validate([
            'total_score' => 'nullable|numeric|min:0',
            'duration_seconds' => 'nullable|integer|min:0',
            'steps_completed' => 'nullable|integer|min:0',
            'total_steps' => 'nullable|integer|min:0',
            'total_mistakes' => 'nullable|integer|min:0',
            'completion_summary' => 'nullable|array',
        ]);
        return $this->successResponse(
            $this->integrity->finish($session, $request->user()->id, null, $telemetry), 'Session completion verified.'
        );
    }

    public function interrupt(Request $request, VrSession $session)
    {
        $input = $request->validate(['reason' => 'required|string|max:255']);
        return $this->integrity->write($session, $request->user()->id, null, function ($locked) use ($input) {
            $locked->update(['session_status' => 'interrupted', 'interrupted_at' => now(),
                'summary_json' => array_merge($locked->summary_json ?? [], ['interrupt' => $input])]);
            return $this->successResponse(['session_id' => $locked->id, 'status' => 'interrupted'], 'Session explicitly interrupted.');
        }, evidenceWrite: false);
    }

    /**
     * Get current active WebXR session.
     * GET /api/v1/vr/webxr/sessions/current
     */
    public function current(Request $request)
    {
        $user = $request->user();

        $sessions = VrSession::where('user_id', $user->id)
            ->whereIn('session_status', ['starting', 'playing'])
            ->orderBy('last_activity_at', 'desc')
            ->with('scene')
            ->limit(2)->get();

        if ($sessions->count() > 1) {
            return $this->errorResponse('Multiple active sessions require reconciliation.', 409, ['code' => 'vr_active_sessions_ambiguous']);
        }
        $session = $sessions->first();

        if (!$session || $session->platform !== 'webxr' || $session->device_id !== null) {
            return $this->successResponse(null, 'No active WebXR session.');
        }
        if ($session->completed_at || $session->completion_verified_at) {
            return $this->errorResponse('Active session contains final facts.', 409, ['code' => 'vr_session_state_conflict']);
        }

        return $this->successResponse([
            'session_id' => $session->id,
            'scene' => $session->scene ? [
                'slug' => $session->scene->slug,
                'title' => $session->scene->title,
            ] : null,
            'status' => $session->session_status,
            'progress' => $session->progress_percentage,
            'completed_steps' => $session->scene ? $this->integrity->acceptedEvidence($session, $session->scene)->pluck('slug')->all() : [],
            'resumable' => $this->learningReadiness->resumeAllowed($user, $session),
            'completion_rule' => $session->completion_rule_snapshot,
            'completion_verified' => (bool) $session->completion_verified_at,
            'current_step' => $session->current_step,
            'started_at' => $session->started_at?->toDateTimeString(),
        ], 'Current session retrieved.');
    }

    /**
     * Get session detail by ID.
     * GET /api/v1/vr/webxr/sessions/{session}
     */
    public function show(Request $request, VrSession $session)
    {
        if ($session->user_id !== $request->user()->id) {
            return $this->errorResponse('Unauthorized.', 403);
        }

        $stepCompletions = VrStepCompletion::where('vr_session_id', $session->id)
            ->with('step:id,slug,title,max_score')
            ->get()
            ->map(fn($c) => [
                'step' => $c->step ? $c->step->slug : null,
                'title' => $c->step ? $c->step->title : null,
                'score' => null,
                'client_score' => $c->score,
                'score_provenance' => $c->metadata['score_provenance'] ?? 'legacy_unverified',
                'time_seconds' => $c->time_seconds,
                'mistakes' => $c->mistakes_count,
            ]);

        return $this->successResponse([
            'session_id' => $session->id,
            'scene' => $session->scene ? $session->scene->slug : null,
            'status' => $session->session_status,
            'total_score' => $session->total_score,
            'score_provenance' => $session->score_provenance ?? 'legacy_unverified',
            'completion_verified' => (bool) $session->completion_verified_at,
            'completion_facts' => $session->completion_facts_json,
            'duration_seconds' => $session->duration_seconds,
            'total_mistakes' => $session->total_mistakes,
            'progress' => $session->progress_percentage,
            'started_at' => $session->started_at?->toDateTimeString(),
            'completed_at' => $session->completed_at?->toDateTimeString(),
            'step_completions' => $stepCompletions,
            'summary' => $session->summary_json,
        ], 'Session detail retrieved.');
    }

}
