<?php

namespace Tests\Feature\Api\V1\Assessment;

use App\Enums\AssessmentStatus;
use App\Enums\AssessmentType;
use App\Enums\QuestionUsageScope;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\QuestionBankItem;
use App\Models\TrainingModule;
use App\Models\User;
use App\Models\UserTrainingProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AssessmentIntroCountTest extends TestCase
{
    use RefreshDatabase;

    public static function bankCases(): array
    {
        return [
            'one pretest' => [AssessmentType::PRETEST, [[QuestionUsageScope::PRETEST, true, false]], 1, 1],
            'one posttest' => [AssessmentType::POSTTEST, [[QuestionUsageScope::POSTTEST, true, false]], 1, 1],
            'both for pretest' => [AssessmentType::PRETEST, [[QuestionUsageScope::BOTH, true, false]], 1, 1],
            'both for posttest' => [AssessmentType::POSTTEST, [[QuestionUsageScope::BOTH, true, false]], 1, 1],
            'inactive specific' => [AssessmentType::PRETEST, [[QuestionUsageScope::PRETEST, false, false]], 1, 0],
            'inactive both' => [AssessmentType::POSTTEST, [[QuestionUsageScope::BOTH, false, false]], 1, 0],
            'wrong pretest scope' => [AssessmentType::PRETEST, [[QuestionUsageScope::POSTTEST, true, false]], 1, 0],
            'wrong posttest scope' => [AssessmentType::POSTTEST, [[QuestionUsageScope::PRETEST, true, false]], 1, 0],
            'empty bank' => [AssessmentType::PRETEST, [], 1, 0],
            'other module specific and both' => [AssessmentType::PRETEST, [
                [QuestionUsageScope::PRETEST, true, true], [QuestionUsageScope::BOTH, true, true],
            ], 1, 0],
            'selection cap and exclusions' => [AssessmentType::PRETEST, [
                [QuestionUsageScope::PRETEST, true, false], [QuestionUsageScope::BOTH, true, false],
                [QuestionUsageScope::BOTH, true, false], [QuestionUsageScope::BOTH, false, false],
                [QuestionUsageScope::POSTTEST, true, false], [QuestionUsageScope::BOTH, true, true],
            ], 2, 2],
            'insufficient bank remains start blocked' => [AssessmentType::PRETEST, [[QuestionUsageScope::PRETEST, true, false]], 2, 1],
            'zero configured selection remains blocked' => [AssessmentType::PRETEST, [[QuestionUsageScope::BOTH, true, false]], 0, 0],
        ];
    }

    #[DataProvider('bankCases')]
    public function test_intro_counts_the_active_applicable_selection(
        AssessmentType $type, array $bank, int $configured, int $expected
    ): void {
        [$student, $module, $assessment] = $this->fixture($type, $configured);
        $otherModule = TrainingModule::factory()->create();
        $eligibleIds = [];
        foreach ($bank as [$scope, $active, $foreign]) {
            $question = $this->question($foreign ? $otherModule : $module, $scope, $active);
            if (!$foreign && $active && in_array($scope->value, [$type->value, QuestionUsageScope::BOTH->value], true)) {
                $eligibleIds[] = $question->id;
            }
        }
        if ($type === AssessmentType::POSTTEST) {
            // Synthetic isolated test prerequisite only; no production readiness changes.
            UserTrainingProgress::create([
                'user_id' => $student->id, 'training_module_id' => $module->id,
                'vr_status' => 'completed',
            ]);
        }
        $intro = $this->actingAs($student)->getJson($this->introUrl($module, $type))
            ->assertOk()->assertJsonPath('data.total_questions', $expected);
        $this->assertNoAnswers($intro->json());
        $this->assertArrayNotHasKey('questions', $intro->json('data'));
        $this->assertArrayNotHasKey('options', $intro->json('data'));
        $start = $this->postJson("/api/v1/assessments/{$assessment->id}/start");
        if ($configured < 1 || count($eligibleIds) < $configured) {
            $start->assertStatus(422);
            $this->assertDatabaseCount('assessment_attempts', 0);
            return;
        }
        $start->assertOk()->assertJsonPath('data.total_questions', $expected);
        $attempt = AssessmentAttempt::with('questionSnapshots')->findOrFail($start->json('data.id'));
        $this->assertSame('captured_complete', $attempt->integrityState());
        $this->assertCount($expected, $attempt->questionSnapshots);
        foreach ($attempt->questionSnapshots as $snapshot) {
            $this->assertContains($snapshot->original_question_id, $eligibleIds);
        }
    }

    public function test_intro_and_start_preserve_authentication_ownership_and_posttest_gate(): void
    {
        [$student, $module, $assessment] = $this->fixture(AssessmentType::PRETEST, 1);
        $question = $this->question($module, QuestionUsageScope::PRETEST);
        $this->getJson($this->introUrl($module, AssessmentType::PRETEST))->assertUnauthorized();
        $this->postJson("/api/v1/assessments/{$assessment->id}/start")->assertUnauthorized();
        $start = $this->actingAs($student)->postJson("/api/v1/assessments/{$assessment->id}/start")->assertOk();
        $id = $start->json('data.id');
        $other = User::factory()->create(['role' => User::ROLE_STUDENT, 'status' => User::STATUS_ACTIVE]);
        $this->actingAs($other)->getJson("/api/v1/assessment-attempts/{$id}")->assertNotFound();
        $this->postJson("/api/v1/assessment-attempts/{$id}/submit", ['answers' => [[
            'question_id' => $question->id, 'option_id' => $question->options()->first()->id,
        ]]])->assertNotFound();
        $this->getJson("/api/v1/assessment-attempts/{$id}/result")->assertNotFound();
        [$postStudent, $postModule, $postAssessment] = $this->fixture(AssessmentType::POSTTEST, 1);
        $this->question($postModule, QuestionUsageScope::POSTTEST);
        $this->actingAs($postStudent)->getJson($this->introUrl($postModule, AssessmentType::POSTTEST))
            ->assertOk()->assertJsonPath('data.total_questions', 1)
            ->assertJsonPath('data.is_eligible', false)->assertJsonPath('data.can_start', false);
        $this->postJson("/api/v1/assessments/{$postAssessment->id}/start")->assertForbidden();
    }

    public function test_live_intro_count_never_replaces_an_existing_immutable_attempt(): void
    {
        [$student, $module, $assessment] = $this->fixture(AssessmentType::PRETEST, 1);
        $question = $this->question($module, QuestionUsageScope::PRETEST);
        $start = $this->actingAs($student)->postJson("/api/v1/assessments/{$assessment->id}/start")->assertOk();
        $id = $start->json('data.id');
        $attempt = AssessmentAttempt::with('questionSnapshots')->findOrFail($id);
        $original = $attempt->getRawOriginal();
        $snapshots = $attempt->questionSnapshots->map->getRawOriginal()->all();
        $question->update(['is_active' => false, 'question_text' => 'Changed live bank']);
        $assessment->update(['number_of_questions_to_take' => 2]);
        $this->getJson($this->introUrl($module, AssessmentType::PRETEST))
            ->assertOk()->assertJsonPath('data.total_questions', 0);
        $this->postJson("/api/v1/assessments/{$assessment->id}/start")
            ->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.total_questions', 1);
        $resumed = AssessmentAttempt::with('questionSnapshots')->findOrFail($id);
        $this->assertTrue($original === $resumed->getRawOriginal(), 'Attempt row must remain unchanged.');
        $this->assertTrue($snapshots === $resumed->questionSnapshots->map->getRawOriginal()->all(), 'Snapshot rows must remain unchanged.');
        $questions = $this->getJson("/api/v1/assessment-attempts/{$id}")->assertOk();
        $this->assertNoAnswers($questions->json());
        $this->assertDatabaseCount('assessment_attempts', 1);
    }

    private function fixture(AssessmentType $type, int $configured): array
    {
        $student = User::factory()->create(['role' => User::ROLE_STUDENT, 'status' => User::STATUS_ACTIVE]);
        $module = TrainingModule::factory()->create();
        $assessment = Assessment::create([
            'module_id' => $module->id, 'type' => $type->value, 'title' => 'Synthetic count regression',
            'status' => AssessmentStatus::ACTIVE->value, 'number_of_questions_to_take' => $configured,
            'randomize_questions' => true, 'randomize_options' => true,
            'passing_score' => 70, 'time_limit_minutes' => 15,
        ]);
        return [$student, $module, $assessment];
    }

    private function question(TrainingModule $module, QuestionUsageScope $scope, bool $active = true): QuestionBankItem
    {
        $question = QuestionBankItem::create([
            'module_id' => $module->id, 'question_text' => 'Synthetic count question',
            'usage_scope' => $scope->value, 'difficulty' => 'medium', 'is_active' => $active,
            'explanation' => 'Must not appear in Intro.',
        ]);
        foreach (['A', 'B'] as $index => $key) {
            $question->options()->create([
                'option_key' => $key, 'option_text' => "Synthetic option {$key}",
                'is_correct' => $index === 0, 'sort_order' => $index + 1,
            ]);
        }
        return $question;
    }

    private function introUrl(TrainingModule $module, AssessmentType $type): string
    {
        $routeType = $type === AssessmentType::PRETEST ? 'pre_test' : 'post_test';
        return "/api/v1/assessments/{$module->slug}/{$routeType}";
    }

    private function assertNoAnswers(array $payload): void
    {
        foreach ($payload as $key => $value) {
            $this->assertNotContains($key, ['is_correct', 'correct_answer', 'correct_option_id', 'correct_option_key']);
            if ($key === 'explanation') {
                $this->assertNull($value);
            }
            if (is_array($value)) {
                $this->assertNoAnswers($value);
            }
        }
    }
}
