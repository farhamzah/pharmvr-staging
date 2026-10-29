<?php

namespace App\Http\Controllers\Api\V1\Assessment;

use App\Exceptions\AssessmentIntegrityException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Assessment\SubmitAssessmentRequest;
use App\Http\Resources\Api\V1\Assessment\AssessmentResource;
use App\Http\Resources\Api\V1\Assessment\AttemptResource;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Services\AssessmentService;
use Illuminate\Support\Facades\Auth;

class AssessmentController extends Controller
{
    protected $service;

    public function __construct(AssessmentService $service)
    {
        $this->service = $service;
    }

    /**
     * Get assessment intro info.
     */
    public function intro($moduleSlug, $type)
    {
        $type = str_replace('_', '', $type); // Normalize pre_test to pretest
        $module = \App\Models\TrainingModule::where('slug', $moduleSlug)->firstOrFail();

        $assessment = Assessment::where('type', $type)
            ->where('module_id', $module->id)
            ->where('status', \App\Enums\AssessmentStatus::ACTIVE->value)
            ->with(['trainingModule'])
            ->firstOrFail();

        return new AssessmentResource($assessment);
    }

    /**
     * Start a new attempt.
     */
    public function start($assessmentId)
    {
        $assessment = Assessment::findOrFail($assessmentId);

        // [NEW] Sequential validation
        $progress = \App\Models\UserTrainingProgress::where('user_id', Auth::id())
            ->where('training_module_id', $assessment->module_id)
            ->first();

        if ($assessment->type === \App\Enums\AssessmentType::POSTTEST) {
            if (!$progress || $progress->vr_status !== 'completed') {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda harus menyelesaikan Simulasi VR terlebih dahulu sebelum dapat mengambil Post-Test.',
                ], 403);
            }
        }

        try {
            $attempt = $this->service->startAttempt(Auth::id(), $assessment);
            
            return response()->json([
                'success' => true,
                'message' => 'Assessment attempt started.',
                'data'    => [
                    'id'            => $attempt->id,
                    'assessment_id' => $assessment->id,
                    'title'         => $assessment->title,
                    'type'          => $assessment->type,
                    'total_questions' => $attempt->questionSnapshots->count(),
                    'started_at'    => $attempt->started_at->toIso8601String(),
                    'status'        => $attempt->status,
                ],
            ]);
        } catch (AssessmentIntegrityException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->httpStatus());
        }
    }

    /**
     * Get questions for an attempt.
     */
    public function questions($attemptId)
    {
        $attempt = AssessmentAttempt::with(['questionSnapshots', 'answers'])
            ->where('id', $attemptId)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        if ($attempt->integrityState() !== 'captured_complete') {
            return response()->json([
                'success' => false,
                'message' => match ($attempt->integrityState()) {
                    'legacy_superseded' => 'This preserved legacy attempt was superseded and is not resumable.',
                    'legacy_unknown' => 'This legacy attempt has no immutable question snapshot.',
                    default => 'This attempt has an incomplete integrity snapshot.',
                },
            ], 409);
        }

        $selectedOptions = $attempt->answers->pluck('option_id', 'question_id');

        return response()->json([
            'success' => true,
            'data'    => [
                'attempt_summary' => [
                    'id'              => $attempt->id,
                    'status'          => $attempt->status,
                    'total_questions' => $attempt->questionSnapshots->count(),
                    'answered_count'  => $attempt->answers->count(),
                ],
                'questions' => $attempt->questionSnapshots
                    ->map(fn ($snapshot) => $snapshot->participantPayload(
                        $selectedOptions->get($snapshot->original_question_id)
                    ))
                    ->values(),
            ],
        ]);
    }

    /**
     * Submit assessment.
     */
    public function submit(SubmitAssessmentRequest $request, $attemptId)
    {
        $attempt = AssessmentAttempt::where('id', $attemptId)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        try {
            $result = $this->service->submitAttempt($attempt, $request->input('answers', []));
        } catch (AssessmentIntegrityException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->httpStatus());
        }

        return new AttemptResource($result);
    }

    /**
     * Get results for an attempt.
     */
    public function results($attemptId)
    {
        $attempt = AssessmentAttempt::where('id', $attemptId)
            ->where('user_id', Auth::id())
            ->with(['assessment.trainingModule', 'questionSnapshots', 'answers'])
            ->firstOrFail();

        if ($attempt->hasIntegritySnapshot() && $attempt->integrityState() !== 'captured_complete') {
            return response()->json([
                'success' => false,
                'message' => 'This attempt has an incomplete integrity snapshot.',
                'integrity' => ['state' => 'captured_incomplete'],
            ], 409);
        }

        return new AttemptResource($attempt);
    }
}
