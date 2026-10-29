<?php

namespace Tests\Feature\Api\V1\Vr;

use App\Models\Scene;
use App\Models\TrainingModule;
use App\Models\User;
use App\Models\UserTrainingProgress;
use App\Models\VrSession;
use App\Services\VrSessionIntegrityService;
use Database\Seeders\SceneSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

/** Canonical blister rule tests. No SOP, method result, or new scoring policy is invented. */
class VrBlisterEvidenceGateTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Scene $scene;
    private VrSession $session;

    protected function setUp(): void
    {
        parent::setUp(); // TestDatabaseGuard proves sqlite :memory: before RefreshDatabase.
        $this->user = User::factory()->create(['role' => User::ROLE_STUDENT, 'status' => User::STATUS_ACTIVE]);
        $module = TrainingModule::factory()->create(['slug' => 'blistering']);
        // Read the canonical definition without executing the seeder or its cleanup operations.
        $definitions = (new ReflectionMethod(SceneSeeder::class, 'getSceneData'))
            ->invoke(new SceneSeeder(), $module->id, $module->id);
        $definition = collect($definitions)->firstWhere('slug', 'blistering');
        $steps = $definition['steps'];
        unset($definition['steps']);
        $this->scene = Scene::create($definition);
        foreach ($steps as $step) {
            $this->scene->steps()->create($step);
        }

        // Disposable assessment evidence is computed by the existing service, never assigned a PASS.
        $fixtureUser = $this->user;
        $completeSyntheticAssessment = function (TrainingModule $fixtureModule, string $type, bool $correct) use ($fixtureUser): void {
            $assessment = \App\Models\Assessment::create([
                'module_id' => $fixtureModule->id, 'type' => $type, 'title' => 'Synthetic authorization fixture',
                'status' => 'active', 'number_of_questions_to_take' => 1, 'passing_score' => 80, 'time_limit_minutes' => 15,
            ]);
            $question = \App\Models\QuestionBankItem::create([
                'module_id' => $fixtureModule->id, 'question_text' => 'Synthetic protocol: A',
                'usage_scope' => 'both', 'difficulty' => 'medium', 'is_active' => true,
            ]);
            foreach (['A', 'B'] as $index => $key) {
                $question->options()->create(['option_key' => $key, 'option_text' => 'Synthetic '.$key,
                    'is_correct' => $key === 'A', 'sort_order' => $index + 1]);
            }
            $service = app(\App\Services\AssessmentService::class);
            $attempt = $service->startAttempt($fixtureUser->id, $assessment);
            $snapshot = $attempt->questionSnapshots->first();
            $attempt = $service->submitAttempt($attempt, [[
                'question_id' => $snapshot->original_question_id,
                'option_id' => collect($snapshot->options_json)->firstWhere('is_correct', $correct)['id'],
            ]]);
            $this->assertNotNull($attempt->completed_at);
            $this->assertSame($correct, (bool) $attempt->passed);
            $this->assertSame($correct ? 100 : 0, $attempt->score);
        };
        $completeSyntheticAssessment($module, 'pretest', false);
        $configuration = app(\App\Services\ProductionPathService::class)->scene($this->scene->canonicalSlug());
        $explicitPrevious = $this->scene->required_previous_scene_id ? Scene::findOrFail($this->scene->required_previous_scene_id) : null;
        foreach (array_unique(array_filter([$configuration['previous_slug'] ?? null, $explicitPrevious?->slug])) as $previousSlug) {
            $previousModule = TrainingModule::firstOrCreate(['slug' => $previousSlug], ['title' => 'Synthetic predecessor', 'is_active' => true]);
            $completeSyntheticAssessment($previousModule, 'posttest', true);
        }
        $decision = app(\App\Services\LearningReadinessService::class)->vrEntryDecision($this->user, $this->scene);
        $this->assertTrue($decision['allowed']);
        $this->assertTrue($decision['pretest_completed']);
        $this->assertFalse($decision['pretest_passed']);
        $this->assertSame('student', $decision['access_mode']);
        $this->session = VrSession::create(app(VrSessionIntegrityService::class)->captureRule($this->scene) + [
            'user_id' => $this->user->id, 'training_module_id' => $module->id,
            'scene_id' => $this->scene->id, 'platform' => 'webxr', 'session_status' => 'playing',
            'started_at' => now()->subMinute(), 'progress_percentage' => 0,
        ]);
        $this->actingAs($this->user);
    }

    private function step(string $slug, array $extra = [])
    {
        return $this->postJson("/api/v1/vr/webxr/sessions/{$this->session->id}/step-complete", $extra + [
            'step_slug' => $slug, 'time_seconds' => 0, 'score' => 0,
        ]);
    }

    private function recordOtherSteps(): void
    {
        foreach (['film_foil_setup', 'run_blistering', 'record_blistering'] as $slug) {
            $this->step($slug)->assertCreated();
        }
    }

    private function finish(array $extra = [])
    {
        return $this->postJson("/api/v1/vr/webxr/sessions/{$this->session->id}/finish", $extra + [
            'total_score' => 0, 'duration_seconds' => 0, 'steps_completed' => 0, 'total_steps' => 0,
        ]);
    }

    private function assertLeakStillRequired(): void
    {
        $this->finish()->assertUnprocessable()
            ->assertJsonPath('errors.code', 'vr_required_steps_incomplete')
            ->assertJsonPath('errors.required_count', 4)
            ->assertJsonPath('errors.completed_required_count', 3)
            ->assertJsonPath('errors.missing_required_steps', ['leak_test']);
        $session = $this->session->fresh();
        $this->assertSame('playing', $session->session_status);
        $this->assertNull($session->completed_at);
        $this->assertNull($session->completion_verified_at);
        $this->assertNull($session->completion_facts_json);
        $this->assertEquals(75, $session->progress_percentage);
        $this->assertDatabaseHas('user_training_progress', [
            'user_id' => $this->user->id, 'training_module_id' => $session->training_module_id,
            'vr_status' => 'available', 'post_test_status' => 'locked',
        ]);
    }

    public function test_canonical_blister_requires_leak_evidence_after_other_three_steps(): void
    {
        $this->assertSame(['film_foil_setup', 'run_blistering', 'leak_test', 'record_blistering'],
            $this->session->completion_rule_snapshot['required_step_slugs']);
        $this->recordOtherSteps();
        $this->assertLeakStillRequired();
        $this->getJson('/api/v1/vr/webxr/sessions/current')->assertOk()
            ->assertJsonPath('data.completed_steps', ['film_foil_setup', 'run_blistering', 'record_blistering'])
            ->assertJsonPath('data.completion_verified', false);
    }

    public function test_visual_qc_telemetry_and_forged_finish_summary_cannot_substitute_for_leak(): void
    {
        $this->recordOtherSteps();
        foreach (['visual_qc_passed', 'leak_test_done', 'step_completed'] as $event) {
            $this->postJson("/api/v1/vr/webxr/sessions/{$this->session->id}/events", [
                'event_type' => $event, 'event_category' => 'step_complete', 'timestamp' => now()->toIso8601String(),
                'payload' => ['step_slug' => 'leak_test', 'passed' => true, 'completed' => true, 'score' => 100],
            ])->assertCreated();
        }
        $this->finish(['steps_completed' => 4, 'total_steps' => 4, 'total_score' => 100,
            'completion_summary' => ['leak_test' => 'passed', 'completion_verified' => true]])
            ->assertUnprocessable()->assertJsonPath('errors.missing_required_steps', ['leak_test']);
        $this->assertDatabaseCount('vr_step_completions', 3);
        $this->assertLeakStillRequired();
    }

    public function test_storyboard_or_ipc_aliases_are_not_canonical_leak_evidence(): void
    {
        $this->recordOtherSteps();
        foreach (['ipc', 'leak_test_done', 'POOR_SEALING', 'LEAK'] as $alias) {
            $this->step($alias)->assertUnprocessable()->assertJsonPath('errors.code', 'vr_foreign_step');
        }
        $this->assertDatabaseCount('vr_step_completions', 3);
        $this->assertLeakStillRequired();
    }

    public function test_pending_legacy_leak_row_and_live_optional_flag_do_not_weaken_captured_rule(): void
    {
        // Test-only relaxation to represent malformed/older nullable rows; no application migration.
        Schema::table('vr_step_completions', fn (Blueprint $table) => $table->timestamp('completed_at')->nullable()->change());
        $this->recordOtherSteps();
        $step = $this->scene->steps()->where('slug', 'leak_test')->firstOrFail();
        $legacy = $this->session->stepCompletions()->create(['scene_step_id' => $step->id,
            'score' => 0, 'time_seconds' => 0, 'completed_at' => null]);
        $before = $legacy->fresh()->getAttributes();
        $step->update(['is_required' => false]); // Synthetic test DB only; snapshot must retain required status.
        $this->assertLeakStillRequired();
        $this->assertSame($before, $legacy->fresh()->getAttributes());
    }

    public function test_canonical_leak_action_completes_rule_without_inventing_a_numeric_procedure(): void
    {
        // PHVR-002B explicitly evaluates the performed check action, not a new physical test protocol.
        // WebXR action tests prove that visual inspection alone does not send this dedicated claim.
        $this->recordOtherSteps();
        $this->step('leak_test')->assertCreated();
        $result = $this->finish()->assertOk()->assertJsonPath('data.completion_verified', true)->json('data');
        $this->assertSame(4, $result['completed_required_count']);
        $this->assertDatabaseHas('user_training_progress', ['user_id' => $this->user->id, 'post_test_status' => 'available']);
        $record = $this->session->stepCompletions()->where('scene_step_id',
            $this->scene->steps()->where('slug', 'leak_test')->value('id'))->firstOrFail();
        $this->assertArrayNotHasKey('validated_contract_version', $record->metadata);
    }
}
