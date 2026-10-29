<?php

namespace App\Http\Controllers\Admin\Api;

use App\Enums\AssessmentType;
use App\Http\Controllers\Controller;
use App\Models\AssessmentAttempt;
use App\Models\Scene;
use App\Services\InstructorScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AdminAttemptController extends Controller
{
    private const STATUSES = ['in_progress', 'completed', 'failed', 'abandoned'];
    private const TYPES = ['pretest', 'posttest'];

    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'search' => ['nullable', 'string', 'max:120'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'module_id' => ['nullable', 'integer', 'exists:training_modules,id'],
            'scene_id' => ['nullable', 'integer', 'exists:scenes,id'],
            'assessment_id' => ['nullable', 'integer', 'exists:assessments,id'],
            'type' => ['nullable', Rule::in(self::TYPES)],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'passed' => ['nullable', Rule::in(['true', 'false', '1', '0'])],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        $filters = $validator->validated();
        $perPage = (int) ($filters['per_page'] ?? 15);
        $query = $this->attemptQuery($filters, $request->user())
            ->orderByDesc('completed_at')
            ->orderByDesc('started_at')
            ->orderByDesc('id');

        $attempts = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Attempts retrieved.',
            'data' => $attempts->getCollection()
                ->map(fn (AssessmentAttempt $attempt) => $this->attemptSummary($attempt))
                ->values(),
            'meta' => [
                'current_page' => $attempts->currentPage(),
                'per_page' => $attempts->perPage(),
                'total' => $attempts->total(),
                'last_page' => $attempts->lastPage(),
            ],
            'errors' => null,
        ]);
    }

    public function show(Request $request, AssessmentAttempt $attempt): JsonResponse
    {
        if (! app(InstructorScopeService::class)->canAccessStudent($request->user(), $attempt->user_id)) {
            return $this->forbidden('You cannot access this attempt outside your assigned cohorts.');
        }

        $attempt->load([
            'user:id,name,email',
            'assessment.trainingModule.scenes',
            'questionSnapshots',
            'answers',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Attempt retrieved.',
            'data' => $this->attemptDetail($attempt),
            'meta' => (object) [],
            'errors' => null,
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'module_id' => ['nullable', 'integer', 'exists:training_modules,id'],
            'scene_id' => ['nullable', 'integer', 'exists:scenes,id'],
            'assessment_id' => ['nullable', 'integer', 'exists:assessments,id'],
            'type' => ['nullable', Rule::in(self::TYPES)],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        $filters = $validator->validated();
        $baseQuery = $this->attemptQuery($filters, $request->user());
        $totalAttempts = (clone $baseQuery)->count();
        $completedQuery = (clone $baseQuery)->where(function ($query) {
            $query->whereNotNull('completed_at')
                ->orWhereIn('status', ['completed', 'failed']);
        });
        $completedAttempts = (clone $completedQuery)->count();
        $passedAttempts = (clone $completedQuery)->where('passed', true)->count();
        $failedAttempts = (clone $completedQuery)->where(function ($query) {
            $query->where('status', 'failed')
                ->orWhere('passed', false);
        })->count();

        return response()->json([
            'success' => true,
            'message' => 'Scores summary retrieved.',
            'data' => [
                'total_attempts' => $totalAttempts,
                'completed_attempts' => $completedAttempts,
                'passed_attempts' => $passedAttempts,
                'failed_attempts' => $failedAttempts,
                'average_score' => $this->averageScore($baseQuery),
                'average_pretest_score' => $this->averageScore($this->typedAttemptQuery($filters, AssessmentType::PRETEST->value, $request->user())),
                'average_posttest_score' => $this->averageScore($this->typedAttemptQuery($filters, AssessmentType::POSTTEST->value, $request->user())),
                'completion_rate' => $this->percentage($completedAttempts, $totalAttempts),
                'pass_rate' => $this->percentage($passedAttempts, $completedAttempts),
            ],
            'meta' => (object) [],
            'errors' => null,
        ]);
    }

    private function attemptQuery(array $filters = [], $actor = null): Builder
    {
        $query = AssessmentAttempt::query()
            ->with(['user:id,name,email', 'assessment.trainingModule.scenes'])
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $nested) use ($search) {
                    $nested->whereHas('user', fn (Builder $userQuery) => $userQuery
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"))
                        ->orWhereHas('assessment', fn (Builder $assessmentQuery) => $assessmentQuery
                            ->where('title', 'like', "%{$search}%")
                            ->orWhereHas('trainingModule', fn (Builder $moduleQuery) => $moduleQuery
                                ->where('title', 'like', "%{$search}%")
                                ->orWhere('slug', 'like', "%{$search}%")));
                });
            })
            ->when($filters['user_id'] ?? null, fn (Builder $query, int $userId) => $query->where('user_id', $userId))
            ->when($filters['assessment_id'] ?? null, fn (Builder $query, int $assessmentId) => $query->where('assessment_id', $assessmentId))
            ->when($filters['module_id'] ?? null, function (Builder $query, int $moduleId) {
                $query->where('context_module_id', $moduleId);
            })
            ->when($filters['scene_id'] ?? null, function (Builder $query, int $sceneId) {
                $moduleId = Scene::whereKey($sceneId)->value('training_module_id');
                $query->where('context_module_id', $moduleId);
            })
            ->when($filters['type'] ?? null, function (Builder $query, string $type) {
                $query->where('context_assessment_type', $type);
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when(array_key_exists('passed', $filters), function (Builder $query) use ($filters) {
                $query->where('passed', in_array((string) $filters['passed'], ['true', '1'], true));
            })
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('started_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('started_at', '<=', $date));

        if ($actor) {
            app(InstructorScopeService::class)->scopeStudentDataForActor($query, $actor);
        }

        return $query;
    }

    private function typedAttemptQuery(array $filters, string $type, $actor = null): Builder
    {
        $filters['type'] = $type;

        return $this->attemptQuery($filters, $actor);
    }

    private function attemptSummary(AssessmentAttempt $attempt): array
    {
        $assessment = $attempt->assessment;
        $module = $attempt->hasIntegritySnapshot()
            ? $attempt->snapshotModuleSummary()
            : null;
        $scene = $this->sceneForAttempt($attempt);
        $integrityState = $attempt->integrityState();

        return [
            'id' => $attempt->id,
            'user_id' => $attempt->user_id,
            'user_name' => $attempt->user?->name,
            'user_email' => $attempt->user?->email,
            'assessment_id' => $attempt->assessment_id,
            'assessment_title' => $attempt->hasIntegritySnapshot()
                ? ($attempt->scoring_config_json['assessment_title'] ?? null)
                : null,
            'assessment_type' => $this->assessmentType($attempt),
            'module_id' => $module['id'] ?? null,
            'module_title' => $module['title'] ?? null,
            'module_slug' => $module['slug'] ?? null,
            'scene_id' => $scene?->id,
            'scene_slug' => $scene?->slug,
            'scene_title' => $scene?->title,
            'score' => $attempt->score,
            'passing_score' => $integrityState === 'captured_complete'
                ? $attempt->snapshotPassingScore()
                : null,
            'passed' => (bool) $attempt->passed,
            'status' => $attempt->status,
            'started_at' => $attempt->started_at?->toISOString(),
            'completed_at' => $attempt->completed_at?->toISOString(),
            'integrity_state' => $integrityState,
        ];
    }

    private function attemptDetail(AssessmentAttempt $attempt): array
    {
        $assessment = $attempt->assessment;
        $module = $attempt->hasIntegritySnapshot()
            ? $attempt->snapshotModuleSummary()
            : null;
        $scene = $this->sceneForAttempt($attempt);
        $integrityState = $attempt->integrityState();
        $snapshots = $attempt->questionSnapshots->keyBy('original_question_id');
        $historicalDetailAvailable = $integrityState === 'captured_complete';

        return [
            'id' => $attempt->id,
            'user' => $attempt->user ? [
                'id' => $attempt->user->id,
                'name' => $attempt->user->name,
                'email' => $attempt->user->email,
            ] : null,
            'assessment' => $assessment ? [
                'id' => $assessment->id,
                'title' => $attempt->hasIntegritySnapshot()
                    ? ($attempt->scoring_config_json['assessment_title'] ?? null)
                    : null,
                'type' => $this->assessmentType($attempt),
                'passing_score' => $historicalDetailAvailable
                    ? $attempt->snapshotPassingScore()
                    : null,
            ] : null,
            'module' => $module,
            'scene' => $scene ? [
                'id' => $scene->id,
                'title' => $scene->title,
                'slug' => $scene->slug,
            ] : null,
            'score' => $attempt->score,
            'passing_score' => $historicalDetailAvailable
                ? $attempt->snapshotPassingScore()
                : null,
            'passed' => (bool) $attempt->passed,
            'status' => $attempt->status,
            'started_at' => $attempt->started_at?->toISOString(),
            'completed_at' => $attempt->completed_at?->toISOString(),
            'answers' => $historicalDetailAvailable
                ? $attempt->answers
                    ->map(fn ($answer) => $this->answerResource(
                        $answer,
                        $snapshots->get($answer->question_id)
                    ))
                    ->values()
                : [],
            'stored_answers' => $historicalDetailAvailable
                ? []
                : $attempt->answers->map(fn ($answer) => [
                    'question_id' => $answer->question_id,
                    'option_id' => $answer->option_id,
                ])->values(),
            'integrity' => [
                'state' => $integrityState,
                'provenance' => $historicalDetailAvailable
                    ? 'immutable_attempt_snapshot'
                    : 'legacy_or_unverified',
                'snapshot_version' => $attempt->snapshot_version,
                'historical_detail_available' => $historicalDetailAvailable,
            ],
            'current_reference' => $attempt->hasIntegritySnapshot() ? null : [
                'assessment_id' => $assessment?->id,
                'assessment_title' => $assessment?->title,
                'assessment_type' => $assessment ? $this->liveAssessmentType($assessment->type) : null,
                'module_id' => $assessment?->module_id,
                'module_title' => $assessment?->trainingModule?->title,
                'module_slug' => $assessment?->trainingModule?->slug,
                'label' => 'current_reference_not_historical_fact',
            ],
        ];
    }

    private function answerResource($answer, $snapshot): array
    {
        $selectedOption = $snapshot->option((int) $answer->option_id);
        $correctOption = $snapshot->correctOption();
        $isCorrect = $selectedOption
            && $correctOption
            && (int) $selectedOption['id'] === (int) $correctOption['id'];

        return [
            'question_id' => $answer->question_id,
            'option_id' => $answer->option_id,
            'question_text' => $snapshot->question_text,
            'selected_answer' => $selectedOption['option_key'] ?? null,
            'selected_answer_text' => $selectedOption['option_text'] ?? null,
            'correct_answer' => $correctOption['option_key'] ?? null,
            'correct_answer_text' => $correctOption['option_text'] ?? null,
            'is_correct' => (bool) $isCorrect,
            'score' => $isCorrect ? 1 : 0,
            'explanation' => $snapshot->explanation,
        ];
    }

    private function sceneForAttempt(AssessmentAttempt $attempt): ?Scene
    {
        $moduleId = $attempt->context_module_id;

        if ($moduleId !== null) {
            return Scene::where('training_module_id', $moduleId)
                ->orderBy('order_index')
                ->first();
        }

        return null;
    }

    private function assessmentType(AssessmentAttempt $attempt): ?string
    {
        if ($attempt->context_assessment_type !== null) {
            return $attempt->context_assessment_type;
        }

        return null;
    }

    private function liveAssessmentType($type): ?string
    {
        return $type instanceof AssessmentType ? $type->value : ($type ? (string) $type : null);
    }

    private function averageScore(Builder $query): float
    {
        return round((float) ((clone $query)->whereNotNull('score')->avg('score') ?? 0), 1);
    }

    private function percentage(int $numerator, int $denominator): float
    {
        if ($denominator <= 0) {
            return 0;
        }

        return round(($numerator / $denominator) * 100, 1);
    }

    private function validationError(array $errors): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Validation failed.',
            'data' => null,
            'meta' => null,
            'errors' => $errors,
        ], 422);
    }

    private function forbidden(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => null,
            'meta' => null,
            'errors' => null,
        ], 403);
    }
}
