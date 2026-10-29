<?php

namespace App\Services;

use App\Enums\AssessmentType;
use App\Enums\AssessmentStatus;
use App\Exceptions\AssessmentIntegrityException;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentQuestionSnapshot;
use App\Models\QuestionBankItem;
use App\Models\UserAnswer;
use App\Models\UserTrainingProgress;
use Illuminate\Support\Facades\DB;

class AssessmentService
{
    /**
     * Generate a localized neural assessment payload for the student.
     * 
     * This method implements the randomization algorithm for both questions 
     * and options to prevent deterministic repetition in subsequent sessions.
     * 
     * @param Assessment $assessment The protocol node to evaluate.
     * @return array The neural payload for the student interface.
     */
    public function generateAssessment(Assessment $assessment): array
    {
        // 1. Fetch eligible active questions from the module's shared repository.
        // We filter by usage_scope (pretest, posttest, or both) and is_active status.
        $query = $assessment->eligibleQuestionBankItems()->with(['options']);

        $questions = $query->get();

        /*
         * 2. Question Randomization Logic:
         * If enabled in the assessment matrix, we use the Fisher-Yates shuffle algorithm 
         * (via Laravel Collection's shuffle) to provide an unpredictable question order.
         */
        if ($assessment->randomize_questions) {
            $questions = $questions->shuffle();
        }

        // 3. Constrain the payload to the configured question count.
        $questions = $questions->take($assessment->number_of_questions_to_take);

        // 4. Transform assets into a secure neural feed.
        $payload = $questions->map(function ($item) use ($assessment) {
            $options = $item->options;

            /*
             * 5. Option Shuffling Logic:
             * This ensures that even if a student recognizes a repeating question, 
             * the multiple-choice positions are randomized (A, B, C, D maps to different text).
             */
            if ($assessment->randomize_options) {
                $options = $options->shuffle();
            }

            return [
                'id' => $item->id,
                'question_text' => $item->question_text,
                'difficulty' => $item->difficulty,
                // Strategic explanation is suppressed during the active evaluation phase for security.
                'explanation' => null, 
                'options' => $options->map(function ($opt) {
                    return [
                        'id' => $opt->id,
                        'option_text' => $opt->option_text,
                        /* 
                         * SECURITY POLICY: NEVER expose the is_correct flag or correct_answer 
                         * in the student API feed to prevent client-side inspection vulnerabilities.
                         */
                    ];
                }),
            ];
        });

        return [
            'assessment_id' => $assessment->id,
            'title' => $assessment->title,
            'description' => $assessment->description,
            'type' => $assessment->type->value,
            'time_limit_minutes' => $assessment->time_limit_minutes,
            'passing_score' => $assessment->passing_score,
            'questions_count' => $payload->count(),
            'questions' => $payload->values()->toArray(),
        ];
    }

    /**
     * Start a new assessment attempt for a user.
     */
    public function startAttempt($userId, Assessment $assessment): AssessmentAttempt
    {
        return DB::transaction(function () use ($userId, $assessment) {
            /** @var Assessment $lockedAssessment */
            $lockedAssessment = Assessment::query()
                ->whereKey($assessment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedAssessment->status !== AssessmentStatus::ACTIVE) {
                throw new AssessmentIntegrityException('This assessment is not active.', 403);
            }

            $activeSnapshotAttempts = AssessmentAttempt::query()
                ->with(['questionSnapshots', 'answers'])
                ->where('user_id', $userId)
                ->where('assessment_id', $lockedAssessment->id)
                ->where('status', 'in_progress')
                ->whereNull('completed_at')
                ->whereNull('superseded_at')
                ->where(function ($query) {
                    $query->whereNotNull('snapshot_version')
                        ->orWhereNotNull('snapshot_status')
                        ->orWhereNotNull('scoring_config_json')
                        ->orWhereNotNull('context_module_id')
                        ->orWhereNotNull('context_assessment_type')
                        ->orWhereHas('questionSnapshots');
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($activeSnapshotAttempts->count() > 1) {
                throw new AssessmentIntegrityException(
                    'Multiple active snapshot-backed attempts were found; assessment start is blocked pending review.',
                    409
                );
            }

            if ($activeSnapshotAttempts->isNotEmpty()) {
                /** @var AssessmentAttempt $activeAttempt */
                $activeAttempt = $activeSnapshotAttempts->first();
                if ($activeAttempt->integrityState() !== 'captured_complete') {
                    throw new AssessmentIntegrityException(
                        'The active assessment attempt has an incomplete integrity snapshot and cannot be resumed safely.',
                        409
                    );
                }

                return $activeAttempt;
            }

            $questionCount = (int) $lockedAssessment->number_of_questions_to_take;
            if ($questionCount < 1) {
                throw new AssessmentIntegrityException(
                    'Assessment configuration is invalid: question count must be greater than zero.'
                );
            }

            $questions = $lockedAssessment->eligibleQuestionBankItems()
                ->with(['options' => fn ($query) => $query->orderBy('sort_order')->orderBy('id')])
                ->orderBy('id')
                ->get();

            if ($questions->count() < $questionCount) {
                throw new AssessmentIntegrityException(sprintf(
                    'Assessment cannot start: %d eligible questions are available, but %d are required.',
                    $questions->count(),
                    $questionCount
                ));
            }

            $questions->each(function (QuestionBankItem $question) {
                if ($question->options->isEmpty()) {
                    throw new AssessmentIntegrityException(
                        "Assessment cannot start: question {$question->id} has no options."
                    );
                }

                if ($question->options->where('is_correct', true)->count() !== 1) {
                    throw new AssessmentIntegrityException(
                        "Assessment cannot start: question {$question->id} must have exactly one correct option."
                    );
                }
            });

            if ($lockedAssessment->randomize_questions) {
                $questions = $questions->shuffle();
            }

            $selectedQuestions = $questions->take($questionCount)->values();
            $legacyActiveAttemptIds = AssessmentAttempt::query()
                ->where('user_id', $userId)
                ->where('assessment_id', $lockedAssessment->id)
                ->where('status', 'in_progress')
                ->whereNull('completed_at')
                ->whereNull('snapshot_version')
                ->whereNull('snapshot_status')
                ->whereNull('superseded_at')
                ->lockForUpdate()
                ->pluck('id');

            $attempt = AssessmentAttempt::create([
                'user_id' => $userId,
                'assessment_id' => $lockedAssessment->id,
                'context_module_id' => $lockedAssessment->module_id,
                'context_assessment_type' => $lockedAssessment->type->value,
                'snapshot_version' => 1,
                'snapshot_status' => 'captured',
                'scoring_config_json' => [
                    'question_count' => $selectedQuestions->count(),
                    'passing_score' => (int) $lockedAssessment->passing_score,
                    'score_formula' => 'percentage_rounded',
                    'assessment_title' => $lockedAssessment->title,
                    'assessment_type' => $lockedAssessment->type->value,
                    'module_id' => (int) $lockedAssessment->module_id,
                    'module_slug' => $lockedAssessment->trainingModule?->slug,
                    'module_title' => $lockedAssessment->trainingModule?->title,
                    'time_limit_minutes' => $lockedAssessment->time_limit_minutes,
                ],
                'status' => 'in_progress',
                'started_at' => now(),
            ]);

            $selectedQuestions->each(function (QuestionBankItem $question, int $index) use ($attempt, $lockedAssessment) {
                $options = $lockedAssessment->randomize_options
                    ? $question->options->shuffle()->values()
                    : $question->options->values();

                AssessmentQuestionSnapshot::create([
                    'assessment_attempt_id' => $attempt->id,
                    'original_question_id' => $question->id,
                    'position' => $index + 1,
                    'question_text' => $question->question_text,
                    'image_url' => $question->getAttribute('image_url'),
                    'difficulty' => $question->difficulty,
                    'explanation' => $question->explanation,
                    'options_json' => $options->map(fn ($option) => [
                        'id' => (int) $option->id,
                        'option_key' => $option->option_key,
                        'option_text' => $option->option_text,
                        'is_correct' => (bool) $option->is_correct,
                    ])->all(),
                ]);
            });

            if ($legacyActiveAttemptIds->isNotEmpty()) {
                // Query builder intentionally avoids changing updated_at or any legacy result facts.
                DB::table('assessment_attempts')
                    ->whereIn('id', $legacyActiveAttemptIds)
                    ->update([
                        'superseded_at' => now(),
                        'superseded_by_attempt_id' => $attempt->id,
                    ]);

                $this->afterLegacyAttemptsSuperseded($attempt);
            }

            return $attempt->load('questionSnapshots');
        });
    }

    /**
     * Submit an assessment attempt and calculate score.
     */
    public function submitAttempt(AssessmentAttempt $attempt, array $answers): AssessmentAttempt
    {
        $normalizedAnswers = collect($answers)->map(fn (array $answer) => [
            'question_id' => (int) ($answer['question_id'] ?? 0),
            'option_id' => (int) ($answer['option_id'] ?? 0),
        ]);

        if ($normalizedAnswers->pluck('question_id')->duplicates()->isNotEmpty()) {
            throw new AssessmentIntegrityException('Each question may only be answered once.');
        }

        $fingerprint = hash('sha256', json_encode(
            $normalizedAnswers->sortBy('question_id')->values()->all(),
            JSON_THROW_ON_ERROR
        ));

        return DB::transaction(function () use ($attempt, $normalizedAnswers, $fingerprint) {
            /** @var AssessmentAttempt $lockedAttempt */
            $lockedAttempt = AssessmentAttempt::query()
                ->with(['assessment', 'questionSnapshots', 'answers'])
                ->whereKey($attempt->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedAttempt->status, ['completed', 'failed'], true)) {
                if ($lockedAttempt->hasIntegritySnapshot()
                    && hash_equals((string) $lockedAttempt->submission_fingerprint, $fingerprint)) {
                    return $lockedAttempt;
                }

                throw new AssessmentIntegrityException(
                    'This assessment attempt has already been finalized with a different submission.',
                    409
                );
            }

            if ($lockedAttempt->status !== 'in_progress') {
                throw new AssessmentIntegrityException('This assessment attempt is not open for submission.', 409);
            }

            if (! $lockedAttempt->hasIntegritySnapshot()) {
                if ($lockedAttempt->isSupersededLegacyAttempt()) {
                    throw new AssessmentIntegrityException(
                        'This preserved legacy attempt was superseded by a snapshot-backed attempt and cannot be submitted.',
                        409
                    );
                }

                throw new AssessmentIntegrityException(
                    'This legacy in-progress attempt has no immutable snapshot and cannot be scored safely.',
                    409
                );
            }

            if ($lockedAttempt->integrityState() !== 'captured_complete') {
                throw new AssessmentIntegrityException(
                    'This attempt has an incomplete integrity snapshot and cannot be scored safely.',
                    409
                );
            }

            $snapshots = $lockedAttempt->questionSnapshots->keyBy('original_question_id');
            $expectedQuestionCount = (int) ($lockedAttempt->scoring_config_json['question_count'] ?? 0);
            $passingScore = $lockedAttempt->snapshotPassingScore();

            if ($expectedQuestionCount < 1
                || $passingScore === null
                || $snapshots->count() !== $expectedQuestionCount) {
                throw new AssessmentIntegrityException('The attempt snapshot is incomplete and cannot be scored safely.', 409);
            }

            $validatedAnswers = $normalizedAnswers->map(function (array $answer) use ($snapshots) {
                /** @var AssessmentQuestionSnapshot|null $snapshot */
                $snapshot = $snapshots->get($answer['question_id']);
                if (! $snapshot) {
                    throw new AssessmentIntegrityException('An answer references a question outside this attempt.');
                }

                $option = $snapshot->option($answer['option_id']);
                if (! $option) {
                    throw new AssessmentIntegrityException('An answer references an option outside its question.');
                }

                return ['answer' => $answer, 'option' => $option];
            });

            $correctCount = $validatedAnswers
                ->filter(fn (array $validated) => ($validated['option']['is_correct'] ?? false) === true)
                ->count();
            $score = (int) round(($correctCount / $expectedQuestionCount) * 100);
            $passed = $score >= $passingScore;

            foreach ($validatedAnswers as $validated) {
                $this->persistAnswer($lockedAttempt, $validated['answer']);
            }

            $this->persistAttemptResult($lockedAttempt, [
                'score' => $score,
                'status' => $passed ? 'completed' : 'failed',
                'passed' => $passed,
                'completed_at' => now(),
                'submission_fingerprint' => $fingerprint,
            ]);

            $this->syncTrainingProgress($lockedAttempt, $passed);

            return $lockedAttempt->refresh()->load(['assessment', 'questionSnapshots', 'answers']);
        });
    }

    protected function persistAnswer(AssessmentAttempt $attempt, array $answer): void
    {
        UserAnswer::create([
            'assessment_attempt_id' => $attempt->id,
            'question_id' => $answer['question_id'],
            'option_id' => $answer['option_id'],
        ]);
    }

    protected function afterLegacyAttemptsSuperseded(AssessmentAttempt $freshAttempt): void
    {
    }

    protected function persistAttemptResult(AssessmentAttempt $attempt, array $result): void
    {
        $attempt->update($result);
    }

    /**
     * Sync the user's training journey progress after an assessment submission.
     */
    protected function syncTrainingProgress(AssessmentAttempt $attempt, bool $passed): void
    {
        $progress = UserTrainingProgress::firstOrCreate(
            [
                'user_id' => $attempt->user_id,
                'training_module_id' => $attempt->context_module_id,
            ],
            [
                'pre_test_status' => 'available',
                'vr_status' => 'locked',
                'post_test_status' => 'locked',
                'status' => 'in_progress',
                'completion_percentage' => 0,
            ]
        );

        $isPreTest = $attempt->context_assessment_type === AssessmentType::PRETEST->value;

        if ($isPreTest) {
            // Pre-Test: status reflects actual score, but always unlocks VR Sim.
            // User can proceed regardless of score — Pre-Test is non-binding.
            $progress->update([
                'pre_test_status' => $passed ? 'passed' : 'failed',
                'vr_status' => 'available',
                'last_active_step' => 'vr_sim',
                'last_accessed_at' => now(),
            ]);
        } else {
            // Post-Test: update based on actual pass/fail result.
            $progress->update([
                'post_test_status' => $passed ? 'passed' : 'failed',
                'last_active_step' => 'post_test',
                'last_accessed_at' => now(),
                'completion_percentage' => $passed ? 100 : $progress->completion_percentage,
                'status' => $passed ? 'completed' : $progress->status,
            ]);
        }

        $this->afterProgressSynchronized($progress);
    }

    protected function afterProgressSynchronized(UserTrainingProgress $progress): void
    {
    }
}
