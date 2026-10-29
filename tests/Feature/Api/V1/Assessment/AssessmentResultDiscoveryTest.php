<?php

namespace Tests\Feature\Api\V1\Assessment;

use App\Enums\AssessmentType;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\QuestionBankItem;
use App\Models\TrainingModule;
use App\Models\User;
use App\Services\AssessmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AssessmentResultDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_attempt_returns_explicit_null_and_preserves_existing_facts(): void
    {
        [$user, $assessment] = $this->fixture();
        $this->actingAs($user)->getJson($this->intro($assessment))->assertOk()
            ->assertJsonStructure(['data' => ['attempt_info' => ['latest_completed_result']]])
            ->assertJsonPath('data.attempt_info.latest_completed_result', null)
            ->assertJsonPath('data.attempt_info.has_previous_attempt', false)
            ->assertJsonPath('data.attempt_info.status', 'not_started')
            ->assertJsonPath('data.total_questions', 1);
        $this->assertDatabaseCount('assessment_attempts', 0);
    }

    public function test_only_active_attempt_is_not_offered_as_a_final_result(): void
    {
        [$user, $assessment] = $this->fixture();
        $attempt = app(AssessmentService::class)->startAttempt($user->id, $assessment);
        $this->actingAs($user)->getJson($this->intro($assessment))->assertOk()
            ->assertJsonPath('data.attempt_info.latest_completed_result', null)
            ->assertJsonPath('data.attempt_info.status', 'in_progress')
            ->assertJsonPath('data.attempt_info.latest_score', null);
        // Existing known-ID metadata behavior is deliberately backward-compatible.
        $this->getJson($this->resultPath($attempt))->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.summary.time_taken_seconds', null);
        $this->assertDatabaseCount('assessment_attempts', 1);
    }

    public static function finalCases(): array
    {
        return ['passing' => [true, 'completed', 100], 'failing' => [false, 'failed', 0]];
    }

    #[DataProvider('finalCases')]
    public function test_final_reference_resolves_to_same_authorized_saved_result(bool $pass, string $status, int $score): void
    {
        [$user, $assessment] = $this->fixture();
        $attempt = $this->complete($user, $assessment, $pass);
        $before = $this->fingerprint();
        $response = $this->actingAs($user)->getJson($this->intro($assessment))->assertOk()
            ->assertJsonPath('data.total_questions', 1)
            ->assertJsonPath('data.attempt_info.latest_completed_result', $this->reference($attempt, 1))
            ->assertJsonPath('data.attempt_info.latest_score', $score)
            ->assertJsonPath('data.attempt_info.highest_score', $score)
            ->assertJsonPath('data.attempt_info.has_passed', $pass);
        $this->assertPrivateContentAbsent($response->json());
        $this->getJson('/api/v1/assessment-attempts/'.$response->json('data.attempt_info.latest_completed_result.attempt_id').'/result')
            ->assertOk()->assertJsonPath('data.id', $attempt->id)
            ->assertJsonPath('data.assessment_id', $assessment->id)
            ->assertJsonPath('data.attempt_number', 1)
            ->assertJsonPath('data.status', $status)->assertJsonPath('data.score', $score)
            ->assertJsonPath('data.passed', $pass)->assertJsonPath('data.summary.time_taken_seconds', 18)
            ->assertJsonPath('data.integrity.provenance', 'immutable_attempt_snapshot');
        $this->assertSame($before, $this->fingerprint());
    }

    public function test_latest_failed_result_does_not_become_the_historical_passing_result(): void
    {
        [$user, $assessment] = $this->fixture();
        $this->complete($user, $assessment, true, '2026-10-10 10:00:00');
        $failed = $this->complete($user, $assessment, false, '2026-10-10 11:00:00');
        $this->actingAs($user)->getJson($this->intro($assessment))->assertOk()
            ->assertJsonPath('data.attempt_info.latest_completed_result', $this->reference($failed, 2))
            ->assertJsonPath('data.attempt_info.status', 'failed')
            ->assertJsonPath('data.attempt_info.latest_score', 0)
            ->assertJsonPath('data.attempt_info.highest_score', 100)
            ->assertJsonPath('data.attempt_info.has_passed', true);
    }

    public function test_new_active_attempt_keeps_an_older_result_separate(): void
    {
        [$user, $assessment] = $this->fixture();
        $saved = $this->complete($user, $assessment, false);
        $this->travelTo(Carbon::parse('2026-10-10 12:00:00'));
        app(AssessmentService::class)->startAttempt($user->id, $assessment);
        $this->actingAs($user)->getJson($this->intro($assessment))->assertOk()
            ->assertJsonPath('data.attempt_info.latest_completed_result', $this->reference($saved, 1))
            ->assertJsonPath('data.attempt_info.status', 'in_progress')
            ->assertJsonPath('data.attempt_info.latest_score', null);
        $this->assertDatabaseCount('assessment_attempts', 2);
    }

    public static function orderingCases(): array
    {
        return [
            'latest completion overrides creation order and score' => ['2026-10-10 13:00:00', '2026-10-10 12:00:00', false],
            'timestamp tie uses greatest id' => ['2026-10-10 12:00:00', '2026-10-10 12:00:00', true],
            'newest of several completed attempts' => ['2026-10-10 12:00:00', '2026-10-10 13:00:00', true],
        ];
    }

    #[DataProvider('orderingCases')]
    public function test_completion_order_is_deterministic(string $firstEnd, string $secondEnd, bool $selectSecond): void
    {
        [$user, $assessment] = $this->fixture();
        $first = $this->complete($user, $assessment, true, '2026-10-10 10:00:00');
        $second = $this->complete($user, $assessment, false, '2026-10-10 11:00:00');
        $first->update(['completed_at' => $firstEnd]);
        $second->update(['completed_at' => $secondEnd]);
        $expected = $this->reference($selectSecond ? $second : $first, $selectSecond ? 2 : 1);
        for ($read = 0; $read < 3; $read++) {
            $this->actingAs($user)->getJson($this->intro($assessment))->assertOk()
                ->assertJsonPath('data.attempt_info.latest_completed_result', $expected)
                ->assertJsonPath('data.attempt_info.latest_score', 0)
                ->assertJsonPath('data.attempt_info.highest_score', 100);
        }
    }

    public function test_other_user_cannot_discover_or_read_a_known_foreign_result(): void
    {
        [$owner, $assessment] = $this->fixture();
        $attempt = $this->complete($owner, $assessment, true);
        $other = $this->student();
        $before = $this->fingerprint();
        $this->actingAs($other)->getJson($this->intro($assessment))->assertOk()
            ->assertJsonPath('data.attempt_info.latest_completed_result', null)
            ->assertJsonPath('data.attempt_info.has_previous_attempt', false)
            ->assertJsonPath('data.attempt_info.highest_score', 0)
            ->assertJsonPath('data.attempt_info.has_passed', false);
        $this->getJson($this->resultPath($attempt))->assertNotFound()
            ->assertJsonPath('message', 'Resource not found.');
        $this->assertSame($before, $this->fingerprint());
    }

    public function test_unauthenticated_intro_and_result_are_denied(): void
    {
        [$user, $assessment] = $this->fixture();
        $attempt = $this->complete($user, $assessment, true);
        $this->getJson($this->intro($assessment))->assertUnauthorized();
        $this->getJson($this->resultPath($attempt))->assertUnauthorized();
    }

    public function test_assessment_module_and_pre_post_type_are_isolated(): void
    {
        [$user, $pre, $question] = $this->fixture();
        $post = $pre->replicate();
        $post->type = AssessmentType::POSTTEST;
        $post->save();
        $question->update(['usage_scope' => \App\Enums\QuestionUsageScope::BOTH->value]);
        [, $otherPre, $otherQuestion] = $this->fixture($user);
        $otherPost = $otherPre->replicate();
        $otherPost->type = AssessmentType::POSTTEST;
        $otherPost->save();
        $otherQuestion->update(['usage_scope' => \App\Enums\QuestionUsageScope::BOTH->value]);

        // Respect unique(module_id, type): two modules, one assessment of each type.
        $assessments = [$pre, $post, $otherPre, $otherPost];
        $this->assertDatabaseCount('assessments', 4);
        $this->assertCount(4, collect($assessments)
            ->map(fn ($assessment) => $assessment->module_id.':'.$assessment->type->value)
            ->unique());
        $foreignUser = $this->student();
        $unrelatedUser = $this->student();
        $cases = [];
        foreach ($assessments as $index => $assessment) {
            $result = $this->complete($user, $assessment, $index % 2 === 0, '2026-10-10 10:00:00');
            // A newer foreign result for the same assessment must never win selection.
            $foreign = $this->complete($foreignUser, $assessment, true, '2026-10-10 11:00:00');
            $cases[] = [$assessment, $result, $foreign];
        }

        $before = $this->fingerprint();
        foreach ($cases as [$assessment, $result, $foreign]) {
            $response = $this->actingAs($user)->getJson($this->intro($assessment))->assertOk()
                ->assertJsonPath('data.id', $assessment->id)
                ->assertJsonPath('data.type', $assessment->type->value)
                ->assertJsonPath('data.module_summary.slug', $assessment->trainingModule->slug)
                ->assertJsonPath('data.attempt_info.latest_completed_result', $this->reference($result, 1))
                ->assertJsonPath('data.attempt_info.latest_score', $result->score);
            $this->assertPrivateContentAbsent($response->json());
            $this->getJson($this->resultPath($result))->assertOk()
                ->assertJsonPath('data.id', $result->id)
                ->assertJsonPath('data.assessment_id', $assessment->id)
                ->assertJsonPath('data.assessment_type', $assessment->type->value)
                ->assertJsonPath('data.module_summary.id', $assessment->module_id);
            $this->getJson($this->resultPath($foreign))->assertNotFound();
            $this->actingAs($unrelatedUser)->getJson($this->intro($assessment))->assertOk()
                ->assertJsonPath('data.attempt_info.latest_completed_result', null)
                ->assertJsonPath('data.attempt_info.has_previous_attempt', false);
        }
        $this->assertSame($before, $this->fingerprint());
    }

    public static function corruptCases(): array
    {
        return array_map(fn ($case) => [$case], array_combine($names = [
            'missing snapshot', 'missing config', 'malformed options', 'wrong option reference',
            'wrong captured module', 'wrong captured type', 'inconsistent captured config',
            'missing score', 'missing start', 'missing completion', 'invalid timestamp',
            'blank timestamp', 'reversed timestamps', 'superseded', 'legacy unverified',
        ], $names));
    }

    #[DataProvider('corruptCases')]
    public function test_missing_or_corrupt_final_record_is_not_advertised(string $case): void
    {
        [$user, $assessment] = $this->fixture();
        $attempt = $this->complete($user, $assessment, true);
        $this->corrupt($attempt, $case);
        $before = $this->fingerprint();
        $response = $this->actingAs($user)->getJson($this->intro($assessment))->assertOk()
            ->assertJsonPath('data.attempt_info.latest_completed_result', null);
        $this->assertArrayHasKey('latest_completed_result', $response->json('data.attempt_info'));
        $this->assertSame($before, $this->fingerprint());
    }

    public function test_corrupt_newest_result_falls_back_to_an_older_readable_result(): void
    {
        [$user, $assessment] = $this->fixture();
        $older = $this->complete($user, $assessment, false, '2026-10-10 10:00:00');
        $broken = $this->complete($user, $assessment, true, '2026-10-10 11:00:00');
        $this->corrupt($broken, 'missing snapshot');
        $this->actingAs($user)->getJson($this->intro($assessment))->assertOk()
            ->assertJsonPath('data.attempt_info.latest_completed_result', $this->reference($older, 1))
            ->assertJsonPath('data.attempt_info.latest_score', 100)
            ->assertJsonPath('data.attempt_info.highest_score', 100);
        $this->getJson($this->resultPath($broken))->assertStatus(409);
        $this->getJson($this->resultPath($older))->assertOk()->assertJsonPath('data.status', 'failed');
    }

    public function test_discovery_and_result_are_read_only_and_preserve_immutable_scoring(): void
    {
        [$user, $assessment, $question] = $this->fixture();
        $attempt = $this->complete($user, $assessment, true);
        $assessment->update(['passing_score' => 10]);
        $question->update(['question_text' => 'Later revision', 'is_active' => false]);
        $question->options()->update(['is_correct' => false]);
        $before = $this->fingerprint();
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete|replace|create|alter|drop)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        $this->actingAs($user)->getJson($this->intro($assessment))->assertOk()
            ->assertJsonPath('data.total_questions', 0)
            ->assertJsonPath('data.attempt_info.latest_completed_result', $this->reference($attempt, 1));
        $this->getJson($this->resultPath($attempt))->assertOk()
            ->assertJsonPath('data.score', 100)->assertJsonPath('data.passed', true)
            ->assertJsonPath('data.summary.passing_score', 80)
            ->assertJsonPath('data.summary.total_questions', 1)
            ->assertJsonPath('data.summary.time_taken_seconds', 18);
        $this->assertSame([], $writes);
        $this->assertSame($before, $this->fingerprint());
        $this->assertDatabaseCount('assessment_attempts', 1);
        $this->assertDatabaseCount('user_answers', 1);
        $this->assertDatabaseCount('vr_step_completions', 0);
    }

    public function test_a_reference_does_not_bypass_later_deletion_or_integrity_checks(): void
    {
        [$user, $assessment] = $this->fixture();
        $attempt = $this->complete($user, $assessment, true);
        $this->actingAs($user)->getJson($this->intro($assessment))->assertOk()
            ->assertJsonPath('data.attempt_info.latest_completed_result.attempt_id', $attempt->id);
        $attempt->questionSnapshots()->delete();
        $this->getJson($this->resultPath($attempt))->assertStatus(409);
        $attempt->delete();
        $this->getJson($this->resultPath($attempt))->assertNotFound();
        $this->getJson($this->intro($assessment))->assertOk()
            ->assertJsonPath('data.attempt_info.latest_completed_result', null);
    }

    public function test_unanswered_final_submission_retains_existing_scoring_semantics(): void
    {
        [$user, $assessment] = $this->fixture();
        $this->travelTo(Carbon::parse('2026-10-10 10:00:00'));
        $attempt = app(AssessmentService::class)->startAttempt($user->id, $assessment);
        $this->travel(18)->seconds();
        $attempt = app(AssessmentService::class)->submitAttempt($attempt, []);
        $this->actingAs($user)->getJson($this->intro($assessment))->assertOk()
            ->assertJsonPath('data.attempt_info.latest_completed_result', $this->reference($attempt, 1));
        $this->getJson($this->resultPath($attempt))->assertOk()
            ->assertJsonPath('data.score', 0)->assertJsonPath('data.passed', false);
    }

    private function corrupt(AssessmentAttempt $attempt, string $case): void
    {
        $changes = match ($case) {
            'missing config' => ['scoring_config_json' => null],
            'wrong captured module' => ['context_module_id' => 99999],
            'wrong captured type' => ['context_assessment_type' => 'posttest'],
            'inconsistent captured config' => ['scoring_config_json' => array_merge($attempt->scoring_config_json, ['module_id' => 99999])],
            'missing score' => ['score' => null],
            'missing start' => ['started_at' => null],
            'missing completion' => ['completed_at' => null],
            'reversed timestamps' => ['completed_at' => '2026-10-09 10:00:00'],
            'superseded' => ['superseded_at' => '2026-10-11 10:00:00'],
            'legacy unverified' => ['snapshot_version' => null, 'snapshot_status' => null,
                'scoring_config_json' => null, 'context_module_id' => null, 'context_assessment_type' => null],
            default => [],
        };
        if ($changes) {
            $attempt->update($changes);
        }
        if (in_array($case, ['missing snapshot', 'legacy unverified'], true)) {
            $attempt->questionSnapshots()->delete();
        } elseif ($case === 'malformed options') {
            $attempt->questionSnapshots()->first()->update(['options_json' => ['not-an-option']]);
        } elseif ($case === 'wrong option reference') {
            $attempt->answers()->update(['option_id' => 99999]);
        } elseif (in_array($case, ['invalid timestamp', 'blank timestamp'], true)) {
            DB::table('assessment_attempts')->where('id', $attempt->id)
                ->update(['completed_at' => $case === 'blank timestamp' ? '' : 'not-a-date']);
        }
    }

    private function student(): User
    {
        return User::factory()->create(['role' => User::ROLE_STUDENT, 'status' => User::STATUS_ACTIVE]);
    }

    private function fixture(?User $user = null): array
    {
        $user ??= $this->student();
        $module = TrainingModule::factory()->create();
        $assessment = Assessment::create(['module_id' => $module->id, 'type' => 'pretest',
            'title' => 'Synthetic discovery', 'status' => 'active', 'number_of_questions_to_take' => 1,
            'randomize_questions' => false, 'randomize_options' => false, 'passing_score' => 80, 'time_limit_minutes' => 15]);
        $question = QuestionBankItem::create(['module_id' => $module->id, 'question_text' => 'Synthetic question',
            'usage_scope' => 'pretest', 'difficulty' => 'medium', 'is_active' => true]);
        foreach (['A', 'B'] as $index => $key) {
            $question->options()->create(['option_key' => $key, 'option_text' => 'Synthetic option',
                'is_correct' => $index === 0, 'sort_order' => $index + 1]);
        }
        return [$user, $assessment, $question];
    }

    private function complete(User $user, Assessment $assessment, bool $pass, string $start = '2026-10-10 10:00:00'): AssessmentAttempt
    {
        $this->travelTo(Carbon::parse($start));
        $attempt = app(AssessmentService::class)->startAttempt($user->id, $assessment);
        $snapshot = $attempt->questionSnapshots->sole();
        $option = collect($snapshot->options_json)->firstWhere('is_correct', $pass);
        $this->travel(18)->seconds();
        return app(AssessmentService::class)->submitAttempt($attempt, [[
            'question_id' => $snapshot->original_question_id, 'option_id' => $option['id'],
        ]]);
    }

    private function intro(Assessment $assessment): string
    {
        return '/api/v1/assessments/'.$assessment->trainingModule->slug.'/'.($assessment->type === AssessmentType::PRETEST ? 'pre_test' : 'post_test');
    }

    private function resultPath(AssessmentAttempt $attempt): string
    {
        return "/api/v1/assessment-attempts/{$attempt->id}/result";
    }

    private function reference(AssessmentAttempt $attempt, int $number): array
    {
        return ['attempt_id' => $attempt->id, 'status' => $attempt->status, 'attempt_number' => $number];
    }

    private function fingerprint(): array
    {
        $hashes = [];
        foreach (DB::select("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name") as $table) {
            $rows = DB::table($table->name)->get()->map(fn ($row) => json_encode((array) $row))->sort()->values()->all();
            $hashes[$table->name] = hash('sha256', json_encode($rows));
        }
        return $hashes;
    }

    private function assertPrivateContentAbsent(array $payload): void
    {
        foreach ($payload as $key => $value) {
            $this->assertNotContains($key, ['user_id', 'answers', 'options', 'is_correct', 'correct_answer',
                'question_text', 'question_snapshots', 'scoring_config_json', 'submission_fingerprint']);
            if (is_array($value)) {
                $this->assertPrivateContentAbsent($value);
            }
        }
    }
}
