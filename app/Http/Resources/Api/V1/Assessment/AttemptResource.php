<?php

namespace App\Http\Resources\Api\V1\Assessment;

use App\Enums\AssessmentType;
use App\Models\AssessmentAttempt;
use App\Models\TrainingModule;
use App\Models\User;
use App\Services\LearningReadinessService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttemptResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $integrityState = $this->integrityState();
        $isVerifiedSnapshot = $integrityState === 'captured_complete';
        $answers = $this->relationLoaded('answers') ? $this->answers : $this->answers()->get();
        $summary = $isVerifiedSnapshot
            ? $this->verifiedSummary($answers)
            : [
                'availability' => 'unavailable',
                'answered_count' => $answers->count(),
                'unavailable_fields' => [
                    'total_questions',
                    'correct_count',
                    'incorrect_count',
                    'passing_score',
                ],
                'time_taken_seconds' => $this->timeTakenSeconds(),
            ];

        $attemptNumber = AssessmentAttempt::where('user_id', $this->user_id)
            ->where('assessment_id', $this->assessment_id)
            ->where('id', '<=', $this->id)
            ->count();
        $assessmentType = $isVerifiedSnapshot ? $this->context_assessment_type : null;

        return [
            'id' => $this->id,
            'assessment_id' => $this->assessment_id,
            'assessment_type' => $assessmentType,
            'module_summary' => $isVerifiedSnapshot ? $this->snapshotModuleSummary() : null,
            'score' => $this->score,
            'percentage' => $this->score === null ? null : $this->score.'%',
            'passed' => (bool) $this->passed,
            'status' => $this->status,
            'attempt_number' => $attemptNumber,
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'summary' => $summary,
            'recommendation' => $this->recommendation($assessmentType),
            'journey_relevance' => match ($assessmentType) {
                AssessmentType::PRETEST->value => 'Pre-test ini diperlukan untuk memverifikasi kesiapan teknis Anda sebelum memasuki simulasi VR.',
                AssessmentType::POSTTEST->value => 'Post-test ini memvalidasi pemahaman Anda setelah menyelesaikan sesi praktis di ruang steril.',
                default => null,
            },
            'integrity' => [
                'state' => $integrityState,
                'provenance' => match ($integrityState) {
                    'captured_complete' => 'immutable_attempt_snapshot',
                    'legacy_superseded' => 'legacy_active_preserved_superseded',
                    default => 'legacy_or_unverified',
                },
                'snapshot_version' => $this->snapshot_version,
                'historical_detail_available' => $isVerifiedSnapshot,
                'transition' => $this->isSupersededLegacyAttempt() ? [
                    'state' => 'superseded_by_snapshot_attempt',
                    'superseded_at' => $this->superseded_at?->toIso8601String(),
                    'superseded_by_attempt_id' => $this->superseded_by_attempt_id,
                ] : null,
            ],
        ];
    }

    private function verifiedSummary($answers): array
    {
        $snapshots = ($this->relationLoaded('questionSnapshots')
            ? $this->questionSnapshots
            : $this->questionSnapshots()->get())->keyBy('original_question_id');
        $correctCount = $answers->filter(function ($answer) use ($snapshots) {
            $snapshot = $snapshots->get($answer->question_id);
            $option = $snapshot?->option((int) $answer->option_id);

            return ($option['is_correct'] ?? false) === true;
        })->count();
        $totalQuestions = (int) $this->scoring_config_json['question_count'];

        return [
            'availability' => 'verified_snapshot',
            'total_questions' => $totalQuestions,
            'answered_count' => $answers->count(),
            'correct_count' => $correctCount,
            'incorrect_count' => $totalQuestions - $correctCount,
            'passing_score' => $this->snapshotPassingScore(),
            'time_taken_seconds' => $this->timeTakenSeconds(),
        ];
    }

    private function timeTakenSeconds(): ?int
    {
        if (! $this->started_at || ! $this->completed_at
            || ! in_array($this->status, ['completed', 'failed'], true)) {
            return null;
        }

        // Unknown or reversed timestamps cannot establish an elapsed duration.
        if ($this->completed_at->lessThan($this->started_at)) {
            return null;
        }

        return (int) $this->started_at->diffInSeconds($this->completed_at, false);
    }

    private function recommendation(?string $assessmentType): array
    {
        if ($this->isSupersededLegacyAttempt()) {
            return [
                'action' => 'Attempt lama telah digantikan',
                'route' => null,
            ];
        }

        $isFinal = $this->completed_at !== null
            && in_array($this->status, ['completed', 'failed'], true);

        if (! $isFinal) {
            $slug = $this->snapshotModuleSummary()['slug'] ?? null;
            $routeType = $assessmentType === AssessmentType::POSTTEST->value ? 'post' : 'pre';

            return [
                'action' => 'Lanjutkan Assessment',
                'route' => $slug ? "/assessment/question/{$slug}/{$routeType}" : null,
            ];
        }

        if ($assessmentType === AssessmentType::PRETEST->value) {
            $user = User::find($this->user_id);
            $module = TrainingModule::find($this->context_module_id);

            if ($user && $module) {
                return app(LearningReadinessService::class)
                    ->recommendationAfterCompletedPretest($user, $module);
            }

            return ['action' => 'Pretest selesai', 'route' => null];
        }

        if ($assessmentType === AssessmentType::POSTTEST->value) {
            return $this->passed
                ? ['action' => 'Selesaikan Pelatihan', 'route' => '/home']
                : ['action' => 'Ulangi Assessment', 'route' => '/assessment-intro'];
        }

        return ['action' => 'Hasil tersimpan', 'route' => null];
    }
}
