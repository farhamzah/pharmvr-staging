<?php

namespace Tests\Feature\Api\V1\Assessment;

use App\Enums\AssessmentStatus;
use App\Enums\AssessmentType;
use App\Enums\QuestionUsageScope;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\QuestionBankItem;
use App\Models\QuestionBankOption;
use App\Models\Scene;
use App\Models\TrainingModule;
use App\Models\User;
use App\Models\UserAnswer;
use App\Models\UserTrainingProgress;
use App\Models\VrSession;
use App\Services\AssessmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Tests\TestCase;

class AssessmentIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_attempt_owner_receives_a_stable_snapshot_without_answer_leakage(): void
    {
        $student = $this->student();
        $otherStudent = $this->student();
        [, $assessment, $questions] = $this->assessmentSet(questionCount: 2);

        $start = $this->actingAs($student)
            ->postJson("/api/v1/assessments/{$assessment->id}/start")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_questions', 2);

        $attemptId = $start->json('data.id');
        $response = $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$attemptId}")
            ->assertOk()
            ->assertJsonPath('data.attempt_summary.total_questions', 2)
            ->assertJsonPath('data.questions.0.explanation', null)
            ->assertJsonPath('data.questions.0.options.0.option_label', 'A');

        $this->assertNoRecursiveKey($response->json('data.questions'), 'is_correct');
        $this->assertNoRecursiveKey($response->json('data.questions'), 'correct_answer');
        $this->assertSame(
            $questions->pluck('id')->sort()->values()->all(),
            collect($response->json('data.questions'))->pluck('id')->sort()->values()->all()
        );

        $this->actingAs($otherStudent)
            ->getJson("/api/v1/assessment-attempts/{$attemptId}")
            ->assertNotFound();
        $foreignPayload = ['answers' => [[
            'question_id' => $questions[0]->id,
            'option_id' => $questions[0]->options->first()->id,
        ]]];
        $this->actingAs($otherStudent)
            ->postJson("/api/v1/assessment-attempts/{$attemptId}/submit", $foreignPayload)
            ->assertNotFound();
        $this->actingAs($otherStudent)
            ->getJson("/api/v1/assessment-attempts/{$attemptId}/result")
            ->assertNotFound();

        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$attemptId}")
            ->assertJsonPath('data.questions.0.question_text', $response->json('data.questions.0.question_text'));
    }

    public function test_repeated_start_returns_the_same_resumable_attempt_without_mutating_snapshot(): void
    {
        $student = $this->student();
        [, $assessment, $questions] = $this->assessmentSet(questionCount: 2);
        $assessment->update([
            'randomize_questions' => true,
            'randomize_options' => true,
        ]);

        $firstStart = $this->actingAs($student)
            ->postJson("/api/v1/assessments/{$assessment->id}/start")
            ->assertOk()
            ->assertJsonPath('success', true);
        $attemptId = $firstStart->json('data.id');
        $attempt = AssessmentAttempt::with('questionSnapshots')->findOrFail($attemptId);
        $startedAt = $attempt->getRawOriginal('started_at');
        $snapshotPackage = $attempt->questionSnapshots->map(fn ($snapshot) => [
            'question_id' => $snapshot->original_question_id,
            'position' => $snapshot->position,
            'option_ids' => collect($snapshot->options_json)->pluck('id')->all(),
        ])->values()->all();

        // A retry must resume before consulting mutable live-bank presentation data.
        $questions->first()->update(['question_text' => 'Changed after initial start']);
        $questions->first()->options()->each(function ($option) {
            $option->update(['sort_order' => 10 - $option->sort_order]);
        });

        $secondStart = $this->actingAs($student)
            ->postJson("/api/v1/assessments/{$assessment->id}/start")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $attemptId)
            ->assertJsonPath('data.total_questions', 2);

        $resumed = AssessmentAttempt::with('questionSnapshots')->findOrFail($attemptId);
        $this->assertSame($startedAt, $resumed->getRawOriginal('started_at'));
        $this->assertSame($snapshotPackage, $resumed->questionSnapshots->map(fn ($snapshot) => [
            'question_id' => $snapshot->original_question_id,
            'position' => $snapshot->position,
            'option_ids' => collect($snapshot->options_json)->pluck('id')->all(),
        ])->values()->all());
        $this->assertDatabaseCount('assessment_attempts', 1);
        $this->assertDatabaseCount('assessment_question_snapshots', 2);
        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$attemptId}/result")
            ->assertOk()
            ->assertJsonPath('data.attempt_number', 1);

        $answers = $resumed->questionSnapshots->map(fn ($snapshot) => [
            'question_id' => $snapshot->original_question_id,
            'option_id' => $snapshot->correctOption()['id'],
        ])->values()->all();
        $this->actingAs($student)
            ->postJson("/api/v1/assessment-attempts/{$attemptId}/submit", ['answers' => $answers])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $retake = $this->actingAs($student)
            ->postJson("/api/v1/assessments/{$assessment->id}/start")
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertNotSame($attemptId, $retake->json('data.id'));
        $this->assertDatabaseCount('assessment_attempts', 2);
        $this->assertDatabaseCount('assessment_question_snapshots', 4);
    }

    public function test_repeated_start_fails_closed_for_an_incomplete_active_snapshot(): void
    {
        $student = $this->student();
        [, $assessment] = $this->assessmentSet(questionCount: 2);
        $attempt = app(AssessmentService::class)->startAttempt($student->id, $assessment);
        $attempt->questionSnapshots()->first()->delete();

        $this->assertSame('captured_incomplete', $attempt->fresh()->integrityState());
        $this->actingAs($student)
            ->postJson("/api/v1/assessments/{$assessment->id}/start")
            ->assertStatus(409)
            ->assertJsonPath(
                'message',
                'The active assessment attempt has an incomplete integrity snapshot and cannot be resumed safely.'
            );

        $this->assertDatabaseCount('assessment_attempts', 1);
        $this->assertDatabaseCount('assessment_question_snapshots', 1);
        $this->assertDatabaseHas('assessment_attempts', [
            'id' => $attempt->id,
            'status' => 'in_progress',
            'completed_at' => null,
        ]);
    }

    public function test_admin_api_and_web_edits_after_start_do_not_change_attempt_scoring_or_history(): void
    {
        config(['app.key' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=']);
        Gate::define('manage-content', fn (User $user) => $user->isAdmin());
        $student = $this->student();
        $admin = $this->admin();
        [$module, $assessment, $questions] = $this->assessmentSet(questionCount: 2, passingScore: 50);
        $attempt = app(AssessmentService::class)->startAttempt($student->id, $assessment);
        $snapshot = $attempt->questionSnapshots->keyBy('original_question_id');
        $first = $questions[0];
        $second = $questions[1];
        $firstCorrect = $snapshot[$first->id]->correctOption();
        $secondWrong = collect($snapshot[$second->id]->options_json)->firstWhere('is_correct', false);

        $this->actingAs($admin)->patchJson("/api/v1/admin/questions/{$first->id}", [
            'question_text' => 'Changed through Admin API',
            'options' => [
                ['key' => 'A', 'text' => 'New wrong A'],
                ['key' => 'B', 'text' => 'New correct B'],
                ['key' => 'C', 'text' => 'New wrong C'],
                ['key' => 'D', 'text' => 'New wrong D'],
            ],
            'correct_answer' => 'B',
            'status' => 'inactive',
        ])->assertOk();

        $this->actingAs($admin)->put("/admin/modules/{$module->id}/questions/{$second->id}", [
            'question_text' => 'Changed through Web Admin',
            'usage_scope' => QuestionUsageScope::PRETEST->value,
            'difficulty' => 'hard',
            'explanation' => 'Changed explanation',
            'is_active' => '1',
            'options' => [
                'A' => 'Web new A',
                'B' => 'Web new B',
                'C' => 'Web new C',
                'D' => 'Web new D',
            ],
            'correct_option' => 'D',
        ])->assertRedirect();

        $this->actingAs($admin)->patchJson("/api/v1/admin/assessments/{$assessment->id}", [
            'passing_score' => 90,
        ])->assertOk();

        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$attempt->id}")
            ->assertOk()
            ->assertJsonFragment(['question_text' => $snapshot[$first->id]->question_text])
            ->assertJsonFragment(['question_text' => $snapshot[$second->id]->question_text]);

        $payload = ['answers' => [
            ['question_id' => $first->id, 'option_id' => $firstCorrect['id']],
            ['question_id' => $second->id, 'option_id' => $secondWrong['id']],
        ]];

        $this->actingAs($student)
            ->postJson("/api/v1/assessment-attempts/{$attempt->id}/submit", $payload)
            ->assertOk()
            ->assertJsonPath('data.score', 50)
            ->assertJsonPath('data.passed', true)
            ->assertJsonPath('data.summary.correct_count', 1)
            ->assertJsonPath('data.summary.answered_count', 2)
            ->assertJsonPath('data.summary.passing_score', 50)
            ->assertJsonPath('data.integrity.provenance', 'immutable_attempt_snapshot');

        $this->actingAs($admin)
            ->getJson("/api/v1/admin/attempts/{$attempt->id}")
            ->assertOk()
            ->assertJsonPath('data.passing_score', 50)
            ->assertJsonPath('data.answers.0.question_text', $snapshot[$first->id]->question_text)
            ->assertJsonPath('data.integrity.provenance', 'immutable_attempt_snapshot');

        $this->actingAs($student)
            ->getJson("/api/v1/vr/modules/{$module->slug}/launch-readiness")
            ->assertOk()
            ->assertJsonPath('data.pretest_completed', true)
            ->assertJsonPath('data.pretest_passed', true);

        $this->actingAs($admin)
            ->delete("/admin/modules/{$module->id}/questions/{$first->id}")
            ->assertRedirect();
        $this->assertDatabaseHas('assessment_question_snapshots', [
            'assessment_attempt_id' => $attempt->id,
            'original_question_id' => $first->id,
            'question_text' => $snapshot[$first->id]->question_text,
        ]);
        $this->assertDatabaseHas('user_answers', [
            'assessment_attempt_id' => $attempt->id,
            'question_id' => $first->id,
            'option_id' => $firstCorrect['id'],
        ]);
        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$attempt->id}/result")
            ->assertOk()
            ->assertJsonPath('data.score', 50);
    }

    public function test_foreign_question_cross_question_option_and_duplicate_question_are_rejected_without_writes(): void
    {
        $student = $this->student();
        [, $assessment, $questions] = $this->assessmentSet(questionCount: 2);
        [, , $foreignQuestions] = $this->assessmentSet(moduleSlug: 'foreign', questionCount: 1);
        $service = app(AssessmentService::class);

        $attempt = $service->startAttempt($student->id, $assessment);
        $crossOptionId = $attempt->questionSnapshots
            ->firstWhere('original_question_id', $questions[1]->id)
            ->options_json[0]['id'];

        $this->actingAs($student)->postJson("/api/v1/assessment-attempts/{$attempt->id}/submit", [
            'answers' => [],
        ])->assertUnprocessable();
        $this->actingAs($student)->postJson("/api/v1/assessment-attempts/{$attempt->id}/submit", [
            'answers' => [['question_id' => $questions[0]->id]],
        ])->assertUnprocessable();
        $this->assertAttemptUntouched($attempt);

        $this->actingAs($student)->postJson("/api/v1/assessment-attempts/{$attempt->id}/submit", [
            'answers' => [[
                'question_id' => $questions[0]->id,
                'option_id' => $crossOptionId,
            ]],
        ])->assertUnprocessable();
        $this->assertAttemptUntouched($attempt);

        $foreignOptionId = $foreignQuestions[0]->options()->first()->id;
        $this->actingAs($student)->postJson("/api/v1/assessment-attempts/{$attempt->id}/submit", [
            'answers' => [[
                'question_id' => $foreignQuestions[0]->id,
                'option_id' => $foreignOptionId,
            ]],
        ])->assertUnprocessable();
        $this->assertAttemptUntouched($attempt);

        $validOptionId = $attempt->questionSnapshots->first()->options_json[0]['id'];
        $this->actingAs($student)->postJson("/api/v1/assessment-attempts/{$attempt->id}/submit", [
            'answers' => [
                ['question_id' => $questions[0]->id, 'option_id' => $validOptionId],
                ['question_id' => $questions[0]->id, 'option_id' => $validOptionId],
            ],
        ])->assertUnprocessable();
        $this->assertAttemptUntouched($attempt);
    }

    public function test_scoring_boundaries_and_pretest_progress_use_snapshot_configuration(): void
    {
        $student = $this->student();
        [, $assessment] = $this->assessmentSet(questionCount: 3, passingScore: 67);
        $scene = Scene::create(['training_module_id' => $assessment->module_id,
            'slug' => $assessment->trainingModule->slug, 'title' => 'Synthetic readiness scene', 'is_active' => true]);
        $scene->steps()->create(['slug' => 'synthetic-observe', 'title' => 'Synthetic observation',
            'order_index' => 1, 'is_required' => true, 'max_score' => 0]);
        $service = app(AssessmentService::class);

        $failedAttempt = $service->startAttempt($student->id, $assessment);
        $allWrong = $failedAttempt->questionSnapshots->map(fn ($snapshot) => [
            'question_id' => $snapshot->original_question_id,
            'option_id' => collect($snapshot->options_json)->firstWhere('is_correct', false)['id'],
        ])->all();
        $failed = $service->submitAttempt($failedAttempt, $allWrong);

        $this->assertSame(0, $failed->score);
        $this->assertFalse((bool) $failed->passed);
        $this->assertDatabaseHas('user_training_progress', [
            'user_id' => $student->id,
            'training_module_id' => $assessment->module_id,
            'pre_test_status' => 'failed',
            'vr_status' => 'available',
        ]);
        $this->actingAs($student)
            ->getJson("/api/v1/vr/modules/{$assessment->trainingModule->slug}/launch-readiness")
            ->assertOk()
            ->assertJsonPath('data.pretest_completed', true)
            ->assertJsonPath('data.pretest_passed', false)
            ->assertJsonPath('data.can_launch_vr', true);

        $boundaryAttempt = $service->startAttempt($student->id, $assessment);
        $boundaryAnswers = $boundaryAttempt->questionSnapshots->values()->map(function ($snapshot, int $index) {
            $option = $index < 2
                ? $snapshot->correctOption()
                : collect($snapshot->options_json)->firstWhere('is_correct', false);

            return ['question_id' => $snapshot->original_question_id, 'option_id' => $option['id']];
        })->all();
        $boundary = $service->submitAttempt($boundaryAttempt, $boundaryAnswers);

        $this->assertSame(67, $boundary->score);
        $this->assertTrue((bool) $boundary->passed);
        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$boundary->id}/result")
            ->assertOk()
            ->assertJsonPath('data.summary.total_questions', 3)
            ->assertJsonPath('data.summary.correct_count', 2)
            ->assertJsonPath('data.summary.incorrect_count', 1);
    }

    public function test_empty_or_invalid_question_bank_blocks_start_without_creating_attempt(): void
    {
        $student = $this->student();
        [, $emptyAssessment] = $this->assessmentSet(moduleSlug: 'empty', questionCount: 0, configuredCount: 1);

        $this->actingAs($student)
            ->postJson("/api/v1/assessments/{$emptyAssessment->id}/start")
            ->assertUnprocessable();
        $this->assertDatabaseCount('assessment_attempts', 0);

        [, $invalidAssessment, $questions] = $this->assessmentSet(moduleSlug: 'invalid', questionCount: 1);
        $questions[0]->options()->update(['is_correct' => false]);

        $this->actingAs($student)
            ->postJson("/api/v1/assessments/{$invalidAssessment->id}/start")
            ->assertUnprocessable();
        $this->assertDatabaseCount('assessment_attempts', 0);

        $invalidAssessment->update(['status' => AssessmentStatus::INACTIVE->value]);
        $questions[0]->options()->first()->update(['is_correct' => true]);
        $this->actingAs($student)
            ->postJson("/api/v1/assessments/{$invalidAssessment->id}/start")
            ->assertForbidden();
        $this->assertDatabaseCount('assessment_attempts', 0);
    }

    public function test_zero_count_empty_options_and_multiple_keys_are_each_rejected_before_attempt_write(): void
    {
        $student = $this->student();

        [, $zeroAssessment] = $this->assessmentSet(moduleSlug: 'zero-count', questionCount: 1);
        $zeroAssessment->update(['number_of_questions_to_take' => 0]);
        $this->actingAs($student)
            ->postJson("/api/v1/assessments/{$zeroAssessment->id}/start")
            ->assertUnprocessable();

        [, $emptyOptionAssessment, $emptyOptionQuestions] = $this->assessmentSet(moduleSlug: 'empty-options', questionCount: 1);
        $emptyOptionQuestions[0]->options()->delete();
        $this->actingAs($student)
            ->postJson("/api/v1/assessments/{$emptyOptionAssessment->id}/start")
            ->assertUnprocessable();

        [, $multiKeyAssessment, $multiKeyQuestions] = $this->assessmentSet(moduleSlug: 'multi-key', questionCount: 1);
        $multiKeyQuestions[0]->options()->where('option_key', 'B')->update(['is_correct' => true]);
        $this->actingAs($student)
            ->postJson("/api/v1/assessments/{$multiKeyAssessment->id}/start")
            ->assertUnprocessable();

        $this->assertDatabaseCount('assessment_attempts', 0);
    }

    public function test_randomized_package_is_persisted_and_resume_order_is_stable(): void
    {
        $student = $this->student();
        [, $assessment] = $this->assessmentSet(moduleSlug: 'randomized', questionCount: 5);
        $assessment->update(['randomize_questions' => true, 'randomize_options' => true]);
        $attempt = app(AssessmentService::class)->startAttempt($student->id, $assessment);
        $expected = $attempt->questionSnapshots
            ->sortBy('position')
            ->map(fn ($snapshot) => [
                'id' => $snapshot->original_question_id,
                'options' => collect($snapshot->options_json)->pluck('id')->all(),
            ])
            ->values()
            ->all();

        $read = fn () => $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$attempt->id}")
            ->assertOk()
            ->json('data.questions');
        $first = $read();
        $second = $read();
        $actual = fn (array $questions) => collect($questions)->map(fn ($question) => [
            'id' => $question['id'],
            'options' => collect($question['options'])->pluck('id')->all(),
        ])->all();

        $this->assertSame($expected, $actual($first));
        $this->assertSame($expected, $actual($second));
    }

    public function test_nonempty_partial_submission_uses_the_full_snapshot_denominator(): void
    {
        $student = $this->student();
        [, $assessment] = $this->assessmentSet(moduleSlug: 'partial', questionCount: 3, passingScore: 34);
        $attempt = app(AssessmentService::class)->startAttempt($student->id, $assessment);
        $first = $attempt->questionSnapshots->first();

        $result = app(AssessmentService::class)->submitAttempt($attempt, [[
            'question_id' => $first->original_question_id,
            'option_id' => $first->correctOption()['id'],
        ]]);

        $this->assertSame(33, $result->score);
        $this->assertFalse((bool) $result->passed);
        $this->assertDatabaseCount('user_answers', 1);
    }

    public function test_identical_retry_is_idempotent_and_changed_retry_conflicts(): void
    {
        $student = $this->student();
        [, $assessment] = $this->assessmentSet(questionCount: 2);
        $attempt = app(AssessmentService::class)->startAttempt($student->id, $assessment);
        $payload = ['answers' => $attempt->questionSnapshots->map(fn ($snapshot) => [
            'question_id' => $snapshot->original_question_id,
            'option_id' => $snapshot->correctOption()['id'],
        ])->all()];

        $this->actingAs($student)
            ->postJson("/api/v1/assessment-attempts/{$attempt->id}/submit", [
                'answers' => array_reverse($payload['answers']),
            ])
            ->assertOk()
            ->assertJsonPath('data.score', 100);
        $completedAt = $attempt->fresh()->completed_at;

        $this->actingAs($student)
            ->postJson("/api/v1/assessment-attempts/{$attempt->id}/submit", $payload)
            ->assertOk()
            ->assertJsonPath('data.score', 100);
        $this->assertDatabaseCount('user_answers', 2);
        $this->assertEquals($completedAt, $attempt->fresh()->completed_at);

        $changedPayload = $payload;
        $firstSnapshot = $attempt->questionSnapshots->first();
        $changedPayload['answers'][0]['option_id'] = collect($firstSnapshot->options_json)
            ->firstWhere('is_correct', false)['id'];
        $this->actingAs($student)
            ->postJson("/api/v1/assessment-attempts/{$attempt->id}/submit", $changedPayload)
            ->assertStatus(409);
        $this->assertDatabaseCount('user_answers', 2);
    }

    public function test_transaction_rolls_back_answers_attempt_and_progress_on_mid_submit_failure(): void
    {
        $student = $this->student();
        [, $assessment] = $this->assessmentSet(questionCount: 2);
        $attempt = app(AssessmentService::class)->startAttempt($student->id, $assessment);
        $answers = $attempt->questionSnapshots->map(fn ($snapshot) => [
            'question_id' => $snapshot->original_question_id,
            'option_id' => $snapshot->correctOption()['id'],
        ])->all();

        $failingService = new class extends AssessmentService
        {
            private int $writes = 0;

            protected function persistAnswer(AssessmentAttempt $attempt, array $answer): void
            {
                parent::persistAnswer($attempt, $answer);
                if (++$this->writes === 1) {
                    throw new RuntimeException('Injected persistence failure.');
                }
            }
        };

        try {
            $failingService->submitAttempt($attempt, $answers);
            $this->fail('Expected injected failure was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected persistence failure.', $exception->getMessage());
        }

        $this->assertAttemptUntouched($attempt);
        $this->assertDatabaseMissing('user_training_progress', [
            'user_id' => $student->id,
            'training_module_id' => $assessment->module_id,
        ]);
    }

    public function test_legacy_completed_attempt_is_readable_and_legacy_active_attempt_is_not_rescored(): void
    {
        $student = $this->student();
        [, $assessment, $questions] = $this->assessmentSet(questionCount: 1);
        $completed = AssessmentAttempt::create([
            'user_id' => $student->id,
            'assessment_id' => $assessment->id,
            'score' => 75,
            'passed' => true,
            'status' => 'completed',
            'started_at' => now()->subMinute(),
            'completed_at' => now(),
        ]);

        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$completed->id}/result")
            ->assertOk()
            ->assertJsonPath('data.score', 75)
            ->assertJsonPath('data.integrity.provenance', 'legacy_or_unverified')
            ->assertJsonPath('data.integrity.state', 'legacy_unknown')
            ->assertJsonPath('data.summary.availability', 'unavailable')
            ->assertJsonMissingPath('data.summary.total_questions')
            ->assertJsonMissingPath('data.summary.correct_count')
            ->assertJsonMissingPath('data.summary.passing_score');

        $active = AssessmentAttempt::create([
            'user_id' => $student->id,
            'assessment_id' => $assessment->id,
            'status' => 'in_progress',
            'started_at' => now(),
        ]);
        $optionId = $questions[0]->options()->first()->id;
        $this->actingAs($student)->postJson("/api/v1/assessment-attempts/{$active->id}/submit", [
            'answers' => [['question_id' => $questions[0]->id, 'option_id' => $optionId]],
        ])->assertStatus(409);
        $this->assertAttemptUntouched($active);
    }

    public function test_fresh_start_preserves_and_supersedes_legacy_active_attempt_with_auditable_provenance(): void
    {
        $student = $this->student();
        [$module, $assessment, $questions] = $this->assessmentSet(questionCount: 1);
        $legacy = AssessmentAttempt::create([
            'user_id' => $student->id,
            'assessment_id' => $assessment->id,
            'score' => null,
            'passed' => false,
            'status' => 'in_progress',
            'started_at' => now()->subDays(10),
        ]);
        $legacyFacts = $legacy->only([
            'score',
            'passed',
            'status',
            'started_at',
            'completed_at',
            'created_at',
            'updated_at',
        ]);

        $start = $this->actingAs($student)
            ->postJson("/api/v1/assessments/{$assessment->id}/start")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.total_questions', 1);
        $freshId = $start->json('data.id');

        $legacy->refresh();
        $this->assertSame('legacy_superseded', $legacy->integrityState());
        $this->assertSame($freshId, $legacy->superseded_by_attempt_id);
        $this->assertNotNull($legacy->superseded_at);
        foreach ($legacyFacts as $field => $value) {
            $this->assertEquals($value, $legacy->getAttribute($field), "Legacy {$field} changed.");
        }
        $this->assertDatabaseMissing('assessment_question_snapshots', [
            'assessment_attempt_id' => $legacy->id,
        ]);

        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$legacy->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'This preserved legacy attempt was superseded and is not resumable.');
        $this->actingAs($student)
            ->postJson("/api/v1/assessment-attempts/{$legacy->id}/submit", [
                'answers' => [[
                    'question_id' => $questions->first()->id,
                    'option_id' => $questions->first()->options->first()->id,
                ]],
            ])
            ->assertStatus(409)
            ->assertJsonPath(
                'message',
                'This preserved legacy attempt was superseded by a snapshot-backed attempt and cannot be submitted.'
            );
        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$legacy->id}/result")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.score', null)
            ->assertJsonPath('data.integrity.state', 'legacy_superseded')
            ->assertJsonPath('data.integrity.provenance', 'legacy_active_preserved_superseded')
            ->assertJsonPath('data.integrity.transition.state', 'superseded_by_snapshot_attempt')
            ->assertJsonPath('data.integrity.transition.superseded_by_attempt_id', $freshId)
            ->assertJsonPath('data.recommendation.action', 'Attempt lama telah digantikan')
            ->assertJsonPath('data.recommendation.route', null);

        $fresh = AssessmentAttempt::with('questionSnapshots')->findOrFail($freshId);
        $snapshot = $fresh->questionSnapshots->first();
        $this->actingAs($student)
            ->postJson("/api/v1/assessment-attempts/{$fresh->id}/submit", ['answers' => [[
                'question_id' => $snapshot->original_question_id,
                'option_id' => $snapshot->correctOption()['id'],
            ]]])
            ->assertOk()
            ->assertJsonPath('data.score', 100)
            ->assertJsonPath('data.integrity.state', 'captured_complete');

        // Even if imported legacy chronology is newer, it is not the current resumable attempt.
        AssessmentAttempt::query()->whereKey($legacy->id)->update([
            'created_at' => now()->addDay(),
        ]);
        $this->actingAs($student)
            ->getJson("/api/v1/assessments/{$module->slug}/pre_test")
            ->assertOk()
            ->assertJsonPath('data.attempt_info.latest_score', 100)
            ->assertJsonPath('data.attempt_info.status', 'completed');

        $this->assertDatabaseCount('assessment_attempts', 2);
        $this->assertDatabaseCount('assessment_question_snapshots', 1);
        $this->assertDatabaseCount('user_answers', 1);
    }

    public function test_invalid_fresh_start_does_not_transition_legacy_attempt(): void
    {
        $student = $this->student();
        [, $assessment, $questions] = $this->assessmentSet(questionCount: 1);
        $legacy = AssessmentAttempt::create([
            'user_id' => $student->id,
            'assessment_id' => $assessment->id,
            'status' => 'in_progress',
            'started_at' => now()->subDay(),
        ]);
        $questions->first()->options()->update(['is_correct' => false]);

        $this->actingAs($student)
            ->postJson("/api/v1/assessments/{$assessment->id}/start")
            ->assertStatus(422);

        $legacy->refresh();
        $this->assertSame('legacy_unknown', $legacy->integrityState());
        $this->assertNull($legacy->superseded_at);
        $this->assertNull($legacy->superseded_by_attempt_id);
        $this->assertDatabaseCount('assessment_attempts', 1);
        $this->assertDatabaseCount('assessment_question_snapshots', 0);
    }

    public function test_legacy_transition_and_fresh_snapshot_roll_back_together(): void
    {
        $student = $this->student();
        [, $assessment] = $this->assessmentSet(questionCount: 1);
        $legacy = AssessmentAttempt::create([
            'user_id' => $student->id,
            'assessment_id' => $assessment->id,
            'status' => 'in_progress',
            'started_at' => now()->subDay(),
        ]);
        $service = new class extends AssessmentService {
            protected function afterLegacyAttemptsSuperseded(AssessmentAttempt $freshAttempt): void
            {
                throw new RuntimeException('Injected failure after legacy transition.');
            }
        };

        try {
            $service->startAttempt($student->id, $assessment);
            $this->fail('Expected injected failure was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected failure after legacy transition.', $exception->getMessage());
        }

        $legacy->refresh();
        $this->assertSame('legacy_unknown', $legacy->integrityState());
        $this->assertNull($legacy->superseded_at);
        $this->assertNull($legacy->superseded_by_attempt_id);
        $this->assertDatabaseCount('assessment_attempts', 1);
        $this->assertDatabaseCount('assessment_question_snapshots', 0);
    }

    public function test_alternative_delivery_and_research_metadata_do_not_create_a_scoring_bypass(): void
    {
        $student = $this->student();
        [$module, $assessment] = $this->assessmentSet(questionCount: 1);

        $preview = $this->actingAs($student)
            ->getJson("/api/v1/modules/{$module->slug}/assessments/pretest/start")
            ->assertOk()
            ->assertJsonPath('data.delivery_mode', 'preview_only')
            ->assertJsonPath('data.can_submit', false);
        $this->assertNoRecursiveKey($preview->json(), 'is_correct');
        $this->assertNoRecursiveKey($preview->json(), 'correct_answer');

        $attempt = app(AssessmentService::class)->startAttempt($student->id, $assessment);
        $snapshot = $attempt->questionSnapshots->first();
        $response = $this->actingAs($student)->postJson(
            "/api/v1/assessment-attempts/{$attempt->id}/submit",
            [
                'answers' => [[
                    'question_id' => $snapshot->original_question_id,
                    'option_id' => $snapshot->correctOption()['id'],
                ]],
                'research_attempt_id' => 999999,
                'practice_mode' => false,
                'user_id' => $this->student()->id,
                'assessment_id' => 999999,
                'score' => 0,
                'passed' => false,
                'status' => 'failed',
            ]
        )->assertOk()
            ->assertJsonPath('data.score', 100)
            ->assertJsonPath('data.passed', true);

        $this->assertNoRecursiveKey($response->json(), 'research_attempt_id');
        $this->assertNoRecursiveKey($response->json(), 'practice_mode');
        $this->assertDatabaseHas('assessment_attempts', [
            'id' => $attempt->id,
            'user_id' => $student->id,
            'assessment_id' => $assessment->id,
            'score' => 100,
            'passed' => true,
        ]);
    }

    public function test_structural_assessment_context_is_locked_after_start_and_history_filters_use_snapshot(): void
    {
        $student = $this->student();
        $admin = $this->admin();
        [$originalModule, $assessment] = $this->assessmentSet(questionCount: 1);
        $otherModule = TrainingModule::factory()->create([
            'title' => 'Other module',
            'slug' => 'other-module',
        ]);
        $otherScene = Scene::create([
            'training_module_id' => $otherModule->id,
            'slug' => 'other-scene',
            'title' => 'Other scene',
            'order_index' => 1,
        ]);
        $attempt = app(AssessmentService::class)->startAttempt($student->id, $assessment);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/assessments/{$assessment->id}", ['module_id' => $otherModule->id])
            ->assertStatus(409);
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/assessments/{$assessment->id}", ['scene_id' => $otherScene->id])
            ->assertStatus(409);
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/assessments/{$assessment->id}", ['type' => AssessmentType::POSTTEST->value])
            ->assertStatus(409);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/assessments/{$assessment->id}", [
                'title' => 'Updated nonstructural title',
                'passing_score' => 99,
            ])
            ->assertOk();

        $this->assertDatabaseHas('assessments', [
            'id' => $assessment->id,
            'module_id' => $originalModule->id,
            'type' => AssessmentType::PRETEST->value,
            'title' => 'Updated nonstructural title',
        ]);
        $this->assertSame($originalModule->id, $attempt->fresh()->context_module_id);
        $this->assertSame(AssessmentType::PRETEST->value, $attempt->fresh()->context_assessment_type);
        $this->assertSame(70, $attempt->fresh()->snapshotPassingScore());

        $this->actingAs($admin)
            ->getJson("/api/v1/admin/attempts?module_id={$originalModule->id}&type=pretest")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.module_id', $originalModule->id)
            ->assertJsonPath('data.0.assessment_type', 'pretest');
        $this->actingAs($admin)
            ->getJson("/api/v1/admin/attempts?module_id={$otherModule->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_structural_assessment_context_can_change_before_the_first_attempt(): void
    {
        $admin = $this->admin();
        [, $assessment] = $this->assessmentSet(questionCount: 1);
        $otherModule = TrainingModule::factory()->create([
            'title' => 'Replacement module',
            'slug' => 'replacement-module',
        ]);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/assessments/{$assessment->id}", [
                'module_id' => $otherModule->id,
                'type' => AssessmentType::POSTTEST->value,
            ])
            ->assertOk()
            ->assertJsonPath('data.module_id', $otherModule->id)
            ->assertJsonPath('data.type', AssessmentType::POSTTEST->value);
    }

    public function test_legacy_answers_remain_ids_only_after_current_bank_changes(): void
    {
        $student = $this->student();
        $admin = $this->admin();
        [, $assessment, $questions] = $this->assessmentSet(questionCount: 1);
        $attempt = AssessmentAttempt::create([
            'user_id' => $student->id,
            'assessment_id' => $assessment->id,
            'score' => 25,
            'passed' => false,
            'status' => 'failed',
            'started_at' => now()->subMinute(),
            'completed_at' => now(),
        ]);
        $option = $questions[0]->options->first();
        UserAnswer::create([
            'assessment_attempt_id' => $attempt->id,
            'question_id' => $questions[0]->id,
            'option_id' => $option->id,
        ]);
        $questions[0]->update(['question_text' => 'Current bank text must not become history']);
        $option->update(['is_correct' => false, 'option_text' => 'Current option text']);
        $option->delete();
        $assessment->update(['passing_score' => 100]);

        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$attempt->id}/result")
            ->assertOk()
            ->assertJsonPath('data.score', 25)
            ->assertJsonPath('data.integrity.state', 'legacy_unknown')
            ->assertJsonPath('data.summary.answered_count', 1)
            ->assertJsonMissingPath('data.summary.correct_count')
            ->assertJsonMissingPath('data.summary.passing_score');

        $this->actingAs($admin)
            ->getJson("/api/v1/admin/attempts/{$attempt->id}")
            ->assertOk()
            ->assertJsonPath('data.score', 25)
            ->assertJsonPath('data.answers', [])
            ->assertJsonPath('data.stored_answers.0.question_id', $questions[0]->id)
            ->assertJsonPath('data.stored_answers.0.option_id', $option->id)
            ->assertJsonPath('data.integrity.state', 'legacy_unknown')
            ->assertJsonPath('data.current_reference.label', 'current_reference_not_historical_fact');
    }

    public function test_incomplete_snapshot_is_blocked_without_falling_back_to_the_live_bank(): void
    {
        $student = $this->student();
        $admin = $this->admin();
        [, $assessment] = $this->assessmentSet(questionCount: 2);
        $attempt = app(AssessmentService::class)->startAttempt($student->id, $assessment);
        $attempt->questionSnapshots->last()->delete();
        $remaining = $attempt->questionSnapshots->first();
        $payload = ['answers' => [[
            'question_id' => $remaining->original_question_id,
            'option_id' => $remaining->options_json[0]['id'],
        ]]];

        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$attempt->id}")
            ->assertStatus(409);
        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$attempt->id}/result")
            ->assertStatus(409)
            ->assertJsonPath('integrity.state', 'captured_incomplete');
        $this->actingAs($student)
            ->postJson("/api/v1/assessment-attempts/{$attempt->id}/submit", $payload)
            ->assertStatus(409);
        $this->assertAttemptUntouched($attempt);

        $this->actingAs($admin)
            ->getJson("/api/v1/admin/attempts/{$attempt->id}")
            ->assertOk()
            ->assertJsonPath('data.answers', [])
            ->assertJsonPath('data.integrity.state', 'captured_incomplete')
            ->assertJsonPath('data.integrity.historical_detail_available', false);
    }

    public function test_pretest_result_recommendation_uses_progress_rules_regardless_of_score(): void
    {
        $student = $this->student();
        [$module, $assessment] = $this->assessmentSet(questionCount: 1);
        $scene = Scene::create(['training_module_id' => $module->id,
            'slug' => $module->slug, 'title' => 'Synthetic readiness scene', 'is_active' => true]);
        $scene->steps()->create(['slug' => 'synthetic-observe', 'title' => 'Synthetic observation',
            'order_index' => 1, 'is_required' => true, 'max_score' => 0]);
        $service = app(AssessmentService::class);

        $failedAttempt = $service->startAttempt($student->id, $assessment);
        $snapshot = $failedAttempt->questionSnapshots->first();
        $wrong = collect($snapshot->options_json)->firstWhere('is_correct', false);
        $failed = $service->submitAttempt($failedAttempt, [[
            'question_id' => $snapshot->original_question_id,
            'option_id' => $wrong['id'],
        ]]);
        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$failed->id}/result")
            ->assertOk()
            ->assertJsonPath('data.passed', false)
            ->assertJsonPath('data.recommendation.action', 'Luncurkan Pelatihan VR')
            ->assertJsonPath('data.recommendation.route', "/vr/launch/{$module->slug}");

        $passedAttempt = $service->startAttempt($student->id, $assessment);
        $snapshot = $passedAttempt->questionSnapshots->first();
        $passed = $service->submitAttempt($passedAttempt, [[
            'question_id' => $snapshot->original_question_id,
            'option_id' => $snapshot->correctOption()['id'],
        ]]);
        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$passed->id}/result")
            ->assertOk()
            ->assertJsonPath('data.passed', true)
            ->assertJsonPath('data.recommendation.action', 'Luncurkan Pelatihan VR');

        VrSession::factory()->create([
            'user_id' => $student->id,
            'training_module_id' => $module->id,
            'scene_id' => null,
            'session_status' => 'playing',
            'last_activity_at' => now(),
        ]);
        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$passed->id}/result")
            ->assertOk()
            ->assertJsonPath('data.recommendation.action', 'Scene terkunci')
            ->assertJsonPath('data.recommendation.route', null);
    }

    public function test_completed_pretest_does_not_bypass_an_unmet_scene_prerequisite(): void
    {
        $student = $this->student();
        [$module, $assessment] = $this->assessmentSet(moduleSlug: 'gowning', questionCount: 1);
        Scene::create([
            'training_module_id' => $module->id,
            'slug' => 'gowning',
            'title' => 'Gowning',
            'order_index' => 1,
        ]);
        $attempt = app(AssessmentService::class)->startAttempt($student->id, $assessment);
        $snapshot = $attempt->questionSnapshots->first();
        $attempt = app(AssessmentService::class)->submitAttempt($attempt, [[
            'question_id' => $snapshot->original_question_id,
            'option_id' => $snapshot->correctOption()['id'],
        ]]);

        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$attempt->id}/result")
            ->assertOk()
            ->assertJsonPath('data.recommendation.action', 'Scene terkunci')
            ->assertJsonPath('data.recommendation.route', null);
    }

    public function test_posttest_context_lock_and_progress_remain_posttest_specific(): void
    {
        $student = $this->student();
        $admin = $this->admin();
        [$module, $posttest] = $this->assessmentSet(
            moduleSlug: 'post-context',
            questionCount: 1,
            type: AssessmentType::POSTTEST
        );
        $attempt = app(AssessmentService::class)->startAttempt($student->id, $posttest);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/assessments/{$posttest->id}", ['type' => AssessmentType::PRETEST->value])
            ->assertStatus(409);
        $snapshot = $attempt->questionSnapshots->first();
        app(AssessmentService::class)->submitAttempt($attempt, [[
            'question_id' => $snapshot->original_question_id,
            'option_id' => $snapshot->correctOption()['id'],
        ]]);

        $this->assertDatabaseHas('user_training_progress', [
            'user_id' => $student->id,
            'training_module_id' => $module->id,
            'post_test_status' => 'passed',
            'status' => 'completed',
        ]);
        $this->assertSame(AssessmentType::POSTTEST->value, $attempt->fresh()->context_assessment_type);
    }

    public function test_recommendations_cover_submit_result_posttest_and_in_progress_contracts(): void
    {
        $student = $this->student();
        [$preModule, $pretest] = $this->assessmentSet(moduleSlug: 'recommend-pre', questionCount: 1);
        $scene = Scene::create(['training_module_id' => $preModule->id,
            'slug' => $preModule->slug, 'title' => 'Synthetic readiness scene', 'is_active' => true]);
        $scene->steps()->create(['slug' => 'synthetic-observe', 'title' => 'Synthetic observation',
            'order_index' => 1, 'is_required' => true, 'max_score' => 0]);
        $preAttempt = app(AssessmentService::class)->startAttempt($student->id, $pretest);
        $preSnapshot = $preAttempt->questionSnapshots->first();
        $preWrong = collect($preSnapshot->options_json)->firstWhere('is_correct', false);

        $this->actingAs($student)
            ->postJson("/api/v1/assessment-attempts/{$preAttempt->id}/submit", ['answers' => [[
                'question_id' => $preSnapshot->original_question_id,
                'option_id' => $preWrong['id'],
            ]]])
            ->assertOk()
            ->assertJsonPath('data.score', 0)
            ->assertJsonPath('data.recommendation.action', 'Luncurkan Pelatihan VR')
            ->assertJsonPath('data.recommendation.route', "/vr/launch/{$preModule->slug}");
        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$preAttempt->id}/result")
            ->assertOk()
            ->assertJsonPath('data.recommendation.action', 'Luncurkan Pelatihan VR');

        $preModule->update(['is_active' => false]);
        $storedAttempt = $preAttempt->fresh()->getAttributes();
        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$preAttempt->id}/result")
            ->assertOk()
            ->assertJsonPath('data.score', 0)
            ->assertJsonPath('data.recommendation.action', 'Scene terkunci')
            ->assertJsonPath('data.recommendation.route', null);
        $this->assertSame($storedAttempt, $preAttempt->fresh()->getAttributes());

        [$postModule, $posttest] = $this->assessmentSet(
            moduleSlug: 'recommend-post',
            questionCount: 1,
            type: AssessmentType::POSTTEST
        );
        UserTrainingProgress::create([
            'user_id' => $student->id,
            'training_module_id' => $postModule->id,
            'pre_test_status' => 'failed',
            'vr_status' => 'completed',
            'post_test_status' => 'available',
            'status' => 'in_progress',
            'completion_percentage' => 80,
        ]);

        $postAttempt = app(AssessmentService::class)->startAttempt($student->id, $posttest);
        $postSnapshot = $postAttempt->questionSnapshots->first();
        $this->actingAs($student)
            ->getJson("/api/v1/assessment-attempts/{$postAttempt->id}/result")
            ->assertOk()
            ->assertJsonPath('data.recommendation.action', 'Lanjutkan Assessment')
            ->assertJsonPath('data.recommendation.route', "/assessment/question/{$postModule->slug}/post");

        $postWrong = collect($postSnapshot->options_json)->firstWhere('is_correct', false);
        $this->actingAs($student)
            ->postJson("/api/v1/assessment-attempts/{$postAttempt->id}/submit", ['answers' => [[
                'question_id' => $postSnapshot->original_question_id,
                'option_id' => $postWrong['id'],
            ]]])
            ->assertOk()
            ->assertJsonPath('data.recommendation.action', 'Ulangi Assessment')
            ->assertJsonPath('data.recommendation.route', '/assessment-intro');

        $postPassAttempt = app(AssessmentService::class)->startAttempt($student->id, $posttest);
        $postPassSnapshot = $postPassAttempt->questionSnapshots->first();
        $this->actingAs($student)
            ->postJson("/api/v1/assessment-attempts/{$postPassAttempt->id}/submit", ['answers' => [[
                'question_id' => $postPassSnapshot->original_question_id,
                'option_id' => $postPassSnapshot->correctOption()['id'],
            ]]])
            ->assertOk()
            ->assertJsonPath('data.recommendation.action', 'Selesaikan Pelatihan')
            ->assertJsonPath('data.recommendation.route', '/home');
    }

    public function test_transaction_rolls_back_when_failure_occurs_after_attempt_or_progress_write(): void
    {
        $student = $this->student();
        [, $assessment] = $this->assessmentSet(questionCount: 1);

        foreach (['attempt', 'progress'] as $point) {
            $attempt = app(AssessmentService::class)->startAttempt($student->id, $assessment);
            $snapshot = $attempt->questionSnapshots->first();
            $answers = [[
                'question_id' => $snapshot->original_question_id,
                'option_id' => $snapshot->correctOption()['id'],
            ]];
            $service = $point === 'attempt'
                ? new class extends AssessmentService {
                    protected function persistAttemptResult(AssessmentAttempt $attempt, array $result): void
                    {
                        parent::persistAttemptResult($attempt, $result);
                        throw new RuntimeException('Injected failure after attempt update.');
                    }
                }
                : new class extends AssessmentService {
                    protected function afterProgressSynchronized(UserTrainingProgress $progress): void
                    {
                        throw new RuntimeException('Injected failure during progress update.');
                    }
                };

            try {
                $service->submitAttempt($attempt, $answers);
                $this->fail('Expected injected failure was not thrown.');
            } catch (RuntimeException) {
                $this->assertAttemptUntouched($attempt);
                $this->assertDatabaseMissing('user_training_progress', [
                    'user_id' => $student->id,
                    'training_module_id' => $assessment->module_id,
                ]);
            }
        }
    }

    private function student(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_STUDENT,
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    private function assessmentSet(
        string $moduleSlug = 'tablet-production',
        int $questionCount = 2,
        ?int $configuredCount = null,
        int $passingScore = 70,
        AssessmentType $type = AssessmentType::PRETEST
    ): array {
        $module = TrainingModule::factory()->create([
            'title' => "Module {$moduleSlug}",
            'slug' => $moduleSlug,
        ]);
        $assessment = Assessment::create([
            'module_id' => $module->id,
            'type' => $type->value,
            'title' => ucfirst($type->value)." {$moduleSlug}",
            'description' => 'Assessment integrity fixture.',
            'status' => AssessmentStatus::ACTIVE->value,
            'number_of_questions_to_take' => $configuredCount ?? $questionCount,
            'randomize_questions' => false,
            'randomize_options' => false,
            'passing_score' => $passingScore,
            'time_limit_minutes' => 15,
        ]);

        $questions = collect();
        for ($questionNumber = 1; $questionNumber <= $questionCount; $questionNumber++) {
            $question = QuestionBankItem::create([
                'module_id' => $module->id,
                'question_text' => "Original question {$questionNumber}",
                'usage_scope' => $type->value,
                'difficulty' => 'medium',
                'explanation' => "Original explanation {$questionNumber}",
                'is_active' => true,
            ]);

            foreach (['A', 'B', 'C', 'D'] as $index => $key) {
                QuestionBankOption::create([
                    'question_bank_item_id' => $question->id,
                    'option_key' => $key,
                    'option_text' => "Question {$questionNumber} option {$key}",
                    'is_correct' => $key === 'A',
                    'sort_order' => $index + 1,
                ]);
            }

            $questions->push($question->load('options'));
        }

        return [$module, $assessment, $questions];
    }

    private function assertAttemptUntouched(AssessmentAttempt $attempt): void
    {
        $this->assertDatabaseCount('user_answers', 0);
        $this->assertDatabaseHas('assessment_attempts', [
            'id' => $attempt->id,
            'status' => 'in_progress',
            'score' => null,
            'completed_at' => null,
            'submission_fingerprint' => null,
        ]);
    }

    private function assertNoRecursiveKey(mixed $value, string $forbiddenKey): void
    {
        if (! is_array($value)) {
            return;
        }

        $this->assertArrayNotHasKey($forbiddenKey, $value);
        foreach ($value as $nested) {
            $this->assertNoRecursiveKey($nested, $forbiddenKey);
        }
    }
}
