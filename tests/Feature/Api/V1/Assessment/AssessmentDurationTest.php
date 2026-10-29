<?php

namespace Tests\Feature\Api\V1\Assessment;

use App\Enums\AssessmentStatus;
use App\Enums\AssessmentType;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\QuestionBankItem;
use App\Models\QuestionBankOption;
use App\Models\TrainingModule;
use App\Models\User;
use App\Services\AssessmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AssessmentDurationTest extends TestCase
{
    use RefreshDatabase;

    public static function validDurations(): array
    {
        return [
            'completion after start' => ['2026-10-10 11:36:31', '2026-10-10 11:36:49', 18],
            'same second' => ['2026-10-10 11:36:31', '2026-10-10 11:36:31', 0],
            'multi minute' => ['2026-10-10 11:36:31', '2026-10-10 11:42:38', 367],
            'midnight and date boundary' => ['2026-10-10 23:59:50', '2026-10-11 00:00:20', 30],
        ];
    }

    #[DataProvider('validDurations')]
    public function test_submit_and_saved_result_report_elapsed_integer_seconds(string $start, string $end, int $seconds): void
    {
        $this->travelTo(Carbon::parse($start));
        [$student, , , $attempt] = $this->fixture();
        $this->travelTo(Carbon::parse($end));
        $snapshot = $attempt->questionSnapshots->sole();
        $this->actingAs($student)->postJson("/api/v1/assessment-attempts/{$attempt->id}/submit", ['answers' => [[
            'question_id' => $snapshot->original_question_id,
            'option_id' => $snapshot->correctOption()['id'],
        ]]])->assertOk()->assertJsonPath('data.summary.time_taken_seconds', $seconds);

        $this->getJson($this->resultPath($attempt))->assertOk()
            ->assertJsonPath('data.summary.time_taken_seconds', $seconds)
            ->assertJsonPath('data.score', 100)->assertJsonPath('data.passed', true);
    }

    public static function unavailableDurations(): array
    {
        return [
            'reversed timestamps' => ['2026-10-10 11:36:49', '2026-10-10 11:36:31', 'completed'],
            'missing start' => [null, '2026-10-10 11:36:49', 'completed'],
            'missing completion' => ['2026-10-10 11:36:31', null, 'completed'],
            'both missing' => [null, null, 'completed'],
            'incomplete attempt' => ['2026-10-10 11:36:31', null, 'in_progress'],
            'incomplete status with timestamps' => ['2026-10-10 11:36:31', '2026-10-10 11:36:49', 'in_progress'],
        ];
    }

    #[DataProvider('unavailableDurations')]
    public function test_unavailable_duration_is_null_without_repairing_saved_data(?string $start, ?string $end, string $status): void
    {
        [$student, , , $attempt] = $this->fixture();
        $attempt->update(['started_at' => $start, 'completed_at' => $end, 'status' => $status]);
        $before = $this->savedRows();
        $this->actingAs($student)->getJson($this->resultPath($attempt))->assertOk()
            ->assertJsonPath('data.summary.time_taken_seconds', null)
            ->assertJsonPath('data.status', $status);
        $this->assertSame($before, $this->savedRows());
    }

    public static function savedScores(): array
    {
        return ['passed' => [true, 100, 'completed'], 'failed' => [false, 0, 'failed']];
    }

    #[DataProvider('savedScores')]
    public function test_saved_immutable_result_preserves_score_status_snapshot_and_evidence(bool $pass, int $score, string $status): void
    {
        $this->travelTo(Carbon::parse('2026-10-10 11:36:31'));
        [$student, $assessment, $question, $attempt] = $this->fixture();
        $snapshot = $attempt->questionSnapshots->sole();
        $option = collect($snapshot->options_json)->firstWhere('is_correct', $pass);
        $this->travelTo(Carbon::parse('2026-10-10 11:36:49'));
        app(AssessmentService::class)->submitAttempt($attempt, [[
            'question_id' => $snapshot->original_question_id, 'option_id' => $option['id'],
        ]]);
        // Live content changes must not rewrite or rescore this historical result.
        $assessment->update(['passing_score' => 0, 'number_of_questions_to_take' => 5]);
        $question->update(['question_text' => 'Later bank revision', 'is_active' => false]);
        $question->options()->update(['is_correct' => false]);
        $before = $this->savedRows();
        $this->travelTo(Carbon::parse('2026-10-12 12:00:00'));
        $first = $this->actingAs($student)->getJson($this->resultPath($attempt))->assertOk()
            ->assertJsonPath('data.id', $attempt->id)->assertJsonPath('data.score', $score)
            ->assertJsonPath('data.passed', $pass)->assertJsonPath('data.status', $status)
            ->assertJsonPath('data.summary.time_taken_seconds', 18)
            ->assertJsonPath('data.summary.passing_score', 80)
            ->assertJsonPath('data.summary.total_questions', 1)
            ->assertJsonPath('data.integrity.provenance', 'immutable_attempt_snapshot');
        $second = $this->getJson($this->resultPath($attempt))->assertOk();
        $this->assertSame($first->json(), $second->json());
        $this->assertSame($before, $this->savedRows());
        $this->assertDatabaseCount('assessment_attempts', 1);
        $this->assertDatabaseCount('assessment_question_snapshots', 1);
        $this->assertDatabaseCount('user_answers', 1);
        $this->assertDatabaseCount('vr_sessions', 0);
    }

    public function test_result_requires_authentication_and_attempt_ownership(): void
    {
        [$student, , , $attempt] = $this->fixture();
        $before = $this->savedRows();
        $this->getJson($this->resultPath($attempt))->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_STUDENT, 'status' => User::STATUS_ACTIVE]))
            ->getJson($this->resultPath($attempt))->assertNotFound();
        $this->actingAs($student)->getJson($this->resultPath($attempt))->assertOk();
        $this->assertSame($before, $this->savedRows());
    }

    public function test_malformed_timestamp_retains_existing_api_error_handling(): void
    {
        [$student, , , $attempt] = $this->fixture();
        DB::table('assessment_attempts')->where('id', $attempt->id)->update(['started_at' => 'not-a-timestamp', 'completed_at' => '2026-10-10 11:36:49', 'status' => 'completed']);
        $before = $this->savedRows();
        $this->actingAs($student)->getJson($this->resultPath($attempt))->assertStatus(500)
            ->assertJsonPath('success', false)->assertJsonPath('message', 'Internal Server Error.');
        $this->assertSame($before, $this->savedRows());
    }

    public function test_legacy_result_keeps_unavailable_summary_and_valid_elapsed_duration(): void
    {
        [$student, , , $attempt] = $this->fixture();
        $attempt->questionSnapshots()->delete();
        $attempt->update(['snapshot_version' => null, 'snapshot_status' => null, 'scoring_config_json' => null,
            'context_module_id' => null, 'context_assessment_type' => null,
            'started_at' => '2026-10-10 11:36:31', 'completed_at' => '2026-10-10 11:36:49', 'status' => 'completed']);
        $before = $this->savedRows();
        $this->actingAs($student)->getJson($this->resultPath($attempt))->assertOk()
            ->assertJsonPath('data.summary.availability', 'unavailable')
            ->assertJsonPath('data.summary.time_taken_seconds', 18)
            ->assertJsonPath('data.integrity.state', 'legacy_unknown');
        $this->assertSame($before, $this->savedRows());
    }

    private function fixture(): array
    {
        $student = User::factory()->create(['role' => User::ROLE_STUDENT, 'status' => User::STATUS_ACTIVE]);
        $module = TrainingModule::factory()->create(['slug' => 'duration-fixture']);
        $assessment = Assessment::create(['module_id' => $module->id, 'type' => AssessmentType::PRETEST->value,
            'title' => 'Synthetic duration fixture', 'status' => AssessmentStatus::ACTIVE->value,
            'number_of_questions_to_take' => 1, 'randomize_questions' => false, 'randomize_options' => false,
            'passing_score' => 80, 'time_limit_minutes' => 15]);
        $question = QuestionBankItem::create(['module_id' => $module->id, 'question_text' => 'Synthetic question',
            'usage_scope' => 'pretest', 'difficulty' => 'medium', 'is_active' => true]);
        foreach (['A', 'B'] as $index => $key) {
            QuestionBankOption::create(['question_bank_item_id' => $question->id, 'option_key' => $key,
                'option_text' => 'Synthetic option '.$key, 'is_correct' => $index === 0, 'sort_order' => $index + 1]);
        }
        $attempt = app(AssessmentService::class)->startAttempt($student->id, $assessment);
        return [$student, $assessment, $question, $attempt];
    }

    private function resultPath(AssessmentAttempt $attempt): string
    {
        return "/api/v1/assessment-attempts/{$attempt->id}/result";
    }

    private function savedRows(): array
    {
        $rows = [];
        foreach (['assessment_attempts', 'assessment_question_snapshots', 'user_answers', 'user_training_progress', 'vr_sessions', 'vr_step_completions'] as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        return $rows;
    }
}
