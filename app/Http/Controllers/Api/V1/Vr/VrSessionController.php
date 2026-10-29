<?php

namespace App\Http\Controllers\Api\V1\Vr;

use App\Http\Controllers\Controller;
use App\Models\TrainingModule;
use App\Models\User;
use App\Models\VrDevice;
use App\Models\VrPairing;
use App\Models\VrSession;
use App\Models\VrSessionEvent;
use App\Models\VrSessionHint;
use App\Models\VrSessionStageResult;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Services\VrSessionIntegrityService;

class VrSessionController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly VrSessionIntegrityService $integrity, private readonly \App\Services\VrSessionStartService $sessionStart)
    {
    }

    /**
     * Helper to validate device token.
     */
    private function validateDevice(Request $request)
    {
        $headsetToken = $request->header('X-VR-Device-Token') ?? $request->device_access_token;
        $headsetId = $request->header('X-VR-Headset-ID');

        if (!$headsetToken) {
            return null;
        }

        // Optimization (Phase 4.1): If Headset ID is provided, use indexed lookup
        if ($headsetId) {
            $device = VrDevice::where('headset_identifier', $headsetId)
                ->where('status', 'active')
                ->first();
            
            if ($device && Hash::check($headsetToken, $device->device_token_hash)) {
                return $device;
            }
            return null;
        }

        // Fallback for legacy calls or if header is missing (High Cost)
        $devices = VrDevice::where('status', 'active')->get();
        return $devices->first(function ($d) use ($headsetToken) {
            return Hash::check($headsetToken, $d->device_token_hash);
        });
    }

    /**
     * Get the current or most recent session for the authenticated mobile user.
     */
    public function current(Request $request)
    {
        $user = $request->user();
        
        $active = VrSession::where('user_id', $user->id)
            ->whereIn('session_status', ['starting', 'playing'])
            ->orderBy('last_activity_at', 'desc')
            ->limit(2)->get();

        if ($active->count() > 1) {
            return $this->errorResponse('Multiple active sessions require reconciliation.', 409, ['code' => 'vr_active_sessions_ambiguous']);
        }
        $session = $active->first();
        if ($session && ($session->completed_at || $session->completion_verified_at)) {
            return $this->errorResponse('Active session contains final facts.', 409, ['code' => 'vr_session_state_conflict']);
        }

        if (!$session) {
            // Check for most recently completed session as a fallback
            $session = VrSession::where('user_id', $user->id)
                ->whereIn('session_status', ['completed', 'interrupted'])
                ->orderBy('updated_at', 'desc')
                ->first();
        }

        if (!$session) {
            return $this->successResponse(null, 'No active or recent VR sessions found.');
        }

        return $this->successResponse($this->formatSessionResponse($session), 'Current session retrieved.');
    }

    /**
     * Get a list of VR sessions for the authenticated mobile user.
     */
    public function index(Request $request)
    {
        /** @var \Illuminate\Database\Eloquent\Builder $query */
        $query = VrSession::with(['user', 'module']);
    }

    /**
     * Show a specific VR session.
     */
    public function show(Request $request, $id)
    {
        $session = VrSession::where('user_id', $request->user()->id)
            ->findOrFail($id);

        return $this->successResponse($this->formatSessionResponse($session), 'Session details retrieved.');
    }

    /**
     * Start a VR training session (Headset Side).
     */
    public function headsetStart(Request $request)
    {
        $request->validate([
            'scene_slug' => 'nullable|string|max:100',
            'replace_session_id' => 'nullable|integer|min:1',
            'training_module_id' => 'required|exists:training_modules,id',
            'device_access_token' => 'required|string',
        ]);

        $device = $this->validateDevice($request);

        if (!$device) {
            return $this->errorResponse('Invalid device access token or device deactivated.', 401);
        }

        $scene = $this->integrity->resolveScene((int) $request->training_module_id, $request->scene_slug);

        if (!$device->user) {
            return $this->errorResponse('Device has no validated user context.', 403);
        }
        $session = $this->sessionStart->start($device->user, $scene, $device, $request->input('replace_session_id'));

        return $this->successResponse([
            'session_id' => $session->id,
            'session_status' => $session->session_status,
            'completed_steps' => $this->integrity->acceptedEvidence($session, $scene)->pluck('slug')->all(),
            'completion_rule' => $session->completion_rule_snapshot,
            'resumable' => true,
        ], 'VR session started.');
    }

    /**
     * Update session progress from the headset.
     */
    public function updateProgress(Request $request, VrSession $session)
    {
        $request->validate([
            'device_access_token' => 'required|string',
            'current_step' => 'nullable|string|max:100',
            'progress_percentage' => 'nullable|integer|min:0|max:100',
            'status' => 'nullable|string|in:starting,playing',
            'summary_payload' => 'nullable|array',
        ]);

        // 1. Validate Device
        $device = $this->validateDevice($request);
        if (!$device || $session->device_id !== $device->id) {
            return $this->errorResponse('Unauthorized or invalid device token.', 401);
        }

        // 2. Security: Ownership
        if ($session->user_id !== $device->user_id) {
            return $this->errorResponse('Session mismatch for this device.', 403);
        }

        // 3. Status Transition Logic
        if (!in_array($session->session_status, ['starting', 'playing'])) {
            return $this->errorResponse("Cannot update progress for a session in status: {$session->session_status}", 422);
        }

        return $this->integrity->write($session, $device->user_id, $device->id, function ($session, $scene) use ($request, $device) {
            $this->integrity->assertStep($scene, $request->current_step);
            $facts = $this->integrity->evidenceFacts($session, $scene);
            $session->update([
                'current_step' => $request->current_step ?? $session->current_step,
                'progress_percentage' => $facts['required_count'] ? (int) floor(100 * $facts['completed_required_count'] / $facts['required_count']) : 0,
                'session_status' => $request->status ?? 'playing',
                'summary_json' => array_merge($session->summary_json ?? [], ['client_progress_telemetry' => $request->only(['current_step', 'progress_percentage', 'summary_payload'])]),
                'last_activity_at' => Carbon::now(),
            ]);

            // Update device heartbeat
            $device->update(['last_seen_at' => Carbon::now()]);

            return $this->successResponse([
                'session_id' => $session->id,
                'session_status' => $session->session_status,
                'progress_percentage' => $session->progress_percentage,
                'current_step' => $session->current_step,
            ], 'Session progress updated.');
        });
    }

    /**
     * Start a VR session from the authenticated mobile side.
     */
    public function mobileStart(Request $request)
    {
        $request->validate([
            'scene_slug' => 'nullable|string|max:100',
            'replace_session_id' => 'nullable|integer|min:1',
            'module_slug' => 'required|string|exists:training_modules,slug',
            'pairing_id' => 'nullable|integer|exists:vr_pairings,id',
            'device_id' => 'nullable|integer|exists:vr_devices,id',
        ]);

        $user = $request->user();
        $module = TrainingModule::where('slug', $request->module_slug)->firstOrFail();

        // 1. Find Device (Latest active paired device)
        $device = VrDevice::where('user_id', $user->id)
            ->where('status', 'active')
            ->orderBy('last_seen_at', 'desc')
            ->first();

        if (!$device) {
            return $this->errorResponse('No active paired Quest 3 device found. Please pair your device first.', 422);
        }

        // 3. Connection Check
        $diffMinutes = $device->last_seen_at ? $device->last_seen_at->diffInMinutes(now()) : 999;
        if ($diffMinutes > 10) {
            return $this->errorResponse('Quest 3 device is offline or standby. Please turn on your headset.', 422);
        }

        $scene = \App\Models\Scene::where('slug', $request->scene_slug ?? \App\Models\Scene::resolveCanonicalSlug($module->slug))->first();
        if ($scene && $scene->training_module_id !== $module->id && $scene->canonicalSlug() !== $module->slug) {
            return $this->errorResponse('Scene/module mismatch.', 422);
        }
        $scene ??= $this->integrity->resolveScene((int) $module->id, $request->scene_slug);

        $session = $this->sessionStart->start($user, $scene, $device, $request->input('replace_session_id'));

        return $this->successResponse([
            'session_id' => $session->id,
            'session_status' => $session->session_status,
            'completed_steps' => $this->integrity->acceptedEvidence($session, $scene)->pluck('slug')->all(),
            'completion_rule' => $session->completion_rule_snapshot,
            'resumable' => true,
            'module' => [
                'id' => $module->id,
                'title' => $module->title,
                'slug' => $module->slug,
            ],
            'device' => [
                'id' => $device->id,
                'name' => $device->device_name,
            ],
            'started_at' => $session->started_at->toDateTimeString(),
            'current_step' => $session->current_step,
            'progress_percentage' => $session->progress_percentage,
            'recommended_frontend_state' => 'vr_session_active'
        ], 'VR session initiated from mobile.');
    }

    /**
     * Complete a VR session from the headset.
     */
    public function completeSession(Request $request, VrSession $session)
    {
        $input = $request->validate([
            'device_access_token' => 'required|string',
            'final_step' => 'nullable|string|max:100',
            'final_progress' => 'nullable|integer|min:0|max:100',
            'completion_summary' => 'nullable|array',
        ]);
        $device = $this->validateDevice($request);
        if (!$device) {
            return $this->errorResponse('Invalid device access token.', 401);
        }
        unset($input['device_access_token']);
        return $this->successResponse(
            $this->integrity->finish($session, $device->user_id, $device->id, $input), 'Session completion verified.'
        );
    }

    public function stepComplete(Request $request, VrSession $session)
    {
        $input = $request->validate([
            'device_access_token' => 'required|string',
            'step_slug' => 'required|string|max:100',
            'score' => 'nullable|numeric|min:0|max:100',
            'time_seconds' => 'required|integer|min:0',
            'mistakes_count' => 'nullable|integer|min:0',
            'metadata' => 'nullable|array',
        ]);
        $device = $this->validateDevice($request);
        if (!$device) {
            return $this->errorResponse('Invalid device access token.', 401);
        }
        unset($input['device_access_token']);
        return $this->successResponse(
            $this->integrity->step($session, $device->user_id, $device->id, $input), 'Step evidence accepted.', 201
        );
    }

    /**
     * Interrupt a VR session from the headset.
     */
    public function interruptSession(Request $request, VrSession $session)
    {
        $request->validate([
            'device_access_token' => 'required|string',
            'reason' => 'required|string|max:255',
            'error_code' => 'nullable|string|max:100',
            'reconnect_recommended' => 'nullable|boolean',
        ]);

        $device = $this->validateDevice($request);
        if (!$device || $session->device_id !== $device->id) {
            return $this->errorResponse('Unauthorized or invalid device token.', 401);
        }

        if (!in_array($session->session_status, ['starting', 'playing'])) {
            return $this->errorResponse("Session is already in finale state: {$session->session_status}", 422);
        }

        return $this->integrity->write($session, $device->user_id, $device->id, function ($session, $scene) use ($request, $device) {
            // Store reason/error in summary_json or current_step
            $summary = $session->summary_json ?? [];
            $summary['interrupt'] = [
                'reason' => $request->reason,
                'error_code' => $request->error_code,
                'reconnect_recommended' => $request->reconnect_recommended,
            ];

            $session->update([
                'session_status' => 'interrupted',
                'interrupted_at' => Carbon::now(),
                'summary_json' => $summary,
                'last_activity_at' => Carbon::now(),
            ]);

            return $this->successResponse([
                'session_id' => $session->id,
                'session_status' => $session->session_status,
            ], 'Session interrupted.');
        }, evidenceWrite: false);
    }

    /**
     * Store a VR session event (Telemetry).
     */
    public function storeEvent(Request $request, VrSession $session)
    {
        $request->validate([
            'device_access_token' => 'required|string',
            'event_type' => 'required|string|max:100',
            'event_timestamp' => 'required|date',
            'event_payload' => 'nullable|array',
        ]);

        // 1. Validate Device
        $device = $this->validateDevice($request);
        if (!$device || $session->device_id !== $device->id) {
            return $this->errorResponse('Unauthorized or invalid device token.', 401);
        }

        // 2. Security: Ensure session belongs to device/user and is active
        if ($session->user_id !== $device->user_id) {
             return $this->errorResponse('Session mismatch or session is not active.', 403);
        }

        return $this->integrity->write($session, $device->user_id, $device->id, function ($session, $scene) use ($request, $device) {
            $this->integrity->assertStep($scene, $request->input('event_payload.step_slug'));
            // 3. Create Event
            $event = $session->events()->create([
                'user_id' => $session->user_id,
                'training_module_id' => $session->training_module_id,
                'device_id' => $device->id,
                'event_type' => $request->event_type,
                'event_timestamp' => $request->event_timestamp,
                'event_payload' => $request->event_payload,
            ]);

            return $this->successResponse([
                'event_id' => $event?->id,
                'event_type' => $event?->event_type,
            ], 'Session event stored successfully.');
        });
    }

    /**
     * Store a specialized VR quiz event.
     */
    public function storeQuizEvent(Request $request, VrSession $session)
    {
        $request->validate([
            'device_access_token' => 'required|string',
            'event_type' => 'required|string|in:quiz_started,quiz_question_shown,quiz_answer_selected,quiz_submitted,quiz_completed',
            'event_timestamp' => 'required|date',
            'event_payload' => 'required|array',
            'event_payload.quiz_id' => 'required|string',
        ]);

        // 1. Validate Device
        $device = $this->validateDevice($request);
        if (!$device || $session->device_id !== $device->id) {
            return $this->errorResponse('Unauthorized or invalid device token.', 401);
        }

        // 2. Security: Ensure session belongs to device/user and is active
        if ($session->user_id !== $device->user_id) {
             return $this->errorResponse('Session mismatch or session is not active.', 403);
        }

        return $this->integrity->write($session, $device->user_id, $device->id, function ($session, $scene) use ($request, $device) {
            $this->integrity->assertStep($scene, $request->input('event_payload.step_slug'));
            // 3. Create Quiz Event using the base telemetry model
            $event = $session->events()->create([
                'user_id' => $session->user_id,
                'training_module_id' => $session->training_module_id,
                'device_id' => $device->id,
                'event_type' => $request->event_type,
                'event_timestamp' => $request->event_timestamp,
                'event_payload' => $request->event_payload,
            ]);

            return $this->successResponse([
                'event_id' => $event?->id,
                'event_type' => $event?->event_type,
                'quiz_id' => $request->event_payload['quiz_id'],
            ], 'In-VR quiz event stored successfully.');
        });
    }

    /**
     * Store a mid-session evaluation stage result (Staged Post-Test Foundation).
     */
    public function storeStageResult(Request $request, VrSession $session)
    {
        $request->validate([
            'device_access_token' => 'required|string',
            'stage_name' => 'required|string|max:100',
            'stage_score' => 'nullable|numeric|min:0|max:100',
            'passed' => 'required|boolean',
            'submitted_at' => 'required|date',
            'metadata' => 'nullable|array',
        ]);

        // 1. Validate Device
        $device = $this->validateDevice($request);
        if (!$device || $session->device_id !== $device->id) {
            return $this->errorResponse('Unauthorized or invalid device token.', 401);
        }

        // 2. Security: Ensure session belongs to device/user and is active
        if ($session->user_id !== $device->user_id) {
             return $this->errorResponse('Session mismatch or session is not active.', 403);
        }

        return $this->integrity->write($session, $device->user_id, $device->id, function ($session, $scene) use ($request, $device) {
            // 3. Create Stage Result
            $result = $session->stageResults()->create([
                'user_id' => $session->user_id,
                'training_module_id' => $session->training_module_id,
                'stage_name' => $request->stage_name,
                'stage_score' => $request->stage_score,
                'passed' => $request->passed,
                'submitted_at' => $request->submitted_at,
                'metadata' => ['client_telemetry' => $request->metadata, 'score_provenance' => 'client_telemetry'],
            ]);

            return $this->successResponse([
                'result_id' => $result?->id,
                'stage_name' => $result?->stage_name,
                'passed' => $result?->passed,
                'score_provenance' => 'client_telemetry',
            ], 'Stage evaluation result stored successfully.');
        });
    }

    /**
     * Store an AI reminder/hint log.
     */
    public function storeHintLog(Request $request, VrSession $session)
    {
        $request->validate([
            'device_access_token' => 'required|string',
            'hint_type' => 'required|string|in:reminder,warning,guide,explain',
            'trigger_reason' => 'required|string|max:100',
            'related_step' => 'nullable|string|max:100',
            'displayed_text' => 'required|string',
            'displayed_at' => 'required|date',
        ]);

        // 1. Validate Device
        $device = $this->validateDevice($request);
        if (!$device || $session->device_id !== $device->id) {
            return $this->errorResponse('Unauthorized or invalid device token.', 401);
        }

        // 2. Security: Ensure session belongs to device/user and is active
        if ($session->user_id !== $device->user_id) {
             return $this->errorResponse('Session mismatch or session is not active.', 403);
        }

        return $this->integrity->write($session, $device->user_id, $device->id, function ($session, $scene) use ($request, $device) {
            $this->integrity->assertStep($scene, $request->related_step);
            // 3. Create Hint Log
            $hint = $session->hints()->create([
                'user_id' => $session->user_id,
                'training_module_id' => $session->training_module_id,
                'hint_type' => $request->hint_type,
                'trigger_reason' => $request->trigger_reason,
                'related_step' => $request->related_step,
                'displayed_text' => $request->displayed_text,
                'displayed_at' => $request->displayed_at,
            ]);

            return $this->successResponse([
                'hint_id' => $hint?->id,
                'hint_type' => $hint?->hint_type,
            ], 'AI hint log stored successfully.');
        });
    }

    /**
     * Store a unified learning event (Multiplexer).
     */
    public function storeUnifiedEvent(Request $request, VrSession $session)
    {
        $request->validate([
            'occurred_at' => 'required|date',
            'category' => 'required|string|in:session_event,quiz_event,stage_result,reminder_event',
            'type' => 'required|string|max:100',
            'payload' => 'required|array',
        ]);

        // Map unified fields to internal method expectations
        $request->merge([
            'event_timestamp' => $request->occurred_at,
            'event_type' => $request->type,
            'event_payload' => $request->payload,
        ]);

        return match ($request->category) {
            'session_event' => $this->storeEvent($request, $session),
            'quiz_event' => $this->storeQuizEvent($request, $session),
            'stage_result' => $this->dispatchStageResult($request, $session),
            'reminder_event' => $this->dispatchHintLog($request, $session),
        };
    }

    private function dispatchStageResult($request, $session)
    {
        $payload = $request->payload;
        $request->merge([
            'stage_name' => $request->type,
            'stage_score' => $payload['stage_score'] ?? null,
            'passed' => $payload['passed'] ?? false,
            'submitted_at' => $request->occurred_at,
            'metadata' => $payload,
        ]);
        return $this->storeStageResult($request, $session);
    }

    private function dispatchHintLog($request, $session)
    {
        $payload = $request->payload;
        $request->merge([
            'hint_type' => $request->type,
            'trigger_reason' => $payload['trigger_reason'] ?? 'unknown',
            'related_step' => $payload['related_step'] ?? null,
            'displayed_text' => $payload['displayed_text'] ?? '',
            'displayed_at' => $request->occurred_at,
        ]);
        return $this->storeHintLog($request, $session);
    }

    /**
     * Format VR session for mobile-side consumption.
     */
    private function formatSessionResponse(VrSession $session)
    {
        $readiness = app(\App\Services\LearningReadinessService::class);
        $owner = $session->user;
        $resumable = $owner && $readiness->resumeAllowed($owner, $session);
        $nextAction = 'Lanjutkan di Headset';
        $nextRoute = 'vr_session_status';

        switch ($session->session_status) {
            case 'completed':
                $nextAction = 'Lihat Ringkasan';
                $nextRoute = 'vr_session_summary';
                break;
            case 'interrupted':
                $nextAction = 'Mulai Ulang Sesi';
                $nextRoute = 'vr_launch_readiness';
                break;
            case 'starting':
                $nextAction = 'Buka VR Quest 3';
                $nextRoute = 'vr_session_status';
                break;
        }

        if ($session->session_status !== 'completed' && !$resumable) {
            $restartAllowed = $session->session_status === 'interrupted'
                && $owner && $session->scene
                && $readiness->vrEntryDecision($owner, $session->scene)['allowed'] === true;
            if (!$restartAllowed) {
                $nextAction = 'Scene terkunci';
                $nextRoute = null;
            }
        }

        return [
            'session_id' => $session->id,
            'session_status' => $session->session_status,
            'module_summary' => [
                'id' => $session->trainingModule->id,
                'title' => $session->trainingModule->title,
                'slug' => $session->trainingModule->slug,
            ],
            'device_summary' => [
                'id' => $session->device?->id,
                'name' => $session->device?->device_name,
                'type' => $session->device?->device_type,
            ],
            'started_at' => $session->started_at ? $session->started_at->toDateTimeString() : null,
            'completed_at' => $session->completed_at ? $session->completed_at->toDateTimeString() : null,
            'interrupted_at' => $session->interrupted_at ? $session->interrupted_at->toDateTimeString() : null,
            'current_step' => $session->current_step,
            'progress_percentage' => $session->progress_percentage,
            'last_activity_at' => $session->last_activity_at ? $session->last_activity_at->toDateTimeString() : null,
            'recommended_next_action' => $nextAction,
            'recommended_next_route' => $nextRoute,
            'completion_verified' => (bool) $session->completion_verified_at,
            'completed_steps' => $session->scene ? $this->integrity->acceptedEvidence($session, $session->scene)->pluck('slug')->all() : [],
            'resumable' => $resumable,
            'completion_rule' => $session->completion_rule_snapshot,
            'score_provenance' => $session->score_provenance ?? 'legacy_unverified',
            'completion_facts' => $session->completion_facts_json,
            'completion_summary' => $session->session_status === 'completed' ? ($session->summary_json ?? []) : null,
        ];
    }
}
