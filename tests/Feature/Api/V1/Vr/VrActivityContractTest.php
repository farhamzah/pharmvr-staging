<?php

namespace Tests\Feature\Api\V1\Vr;

use App\Models\Scene;
use App\Models\TrainingModule;
use App\Models\User;
use App\Models\VrSession;
use App\Services\VrSessionIntegrityService;
use Database\Seeders\SceneSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

/** Backend acceptance contract, paired with actual learner-action tests in WebXR. */
class VrActivityContractTest extends TestCase
{
    use RefreshDatabase;

    public static function openActivities(): array
    {
        $cases = [];
        foreach ([
            'final_mixing' => ['check_material', 'load_granules', 'add_lubricant', 'run_mixing', 'record_mixing'],
            'coating' => ['prepare_solution', 'load_tablets', 'run_coating', 'coating_qc'],
            'production_corridor' => ['follow_personnel_path', 'check_line_clearance'],
            'blistering' => ['leak_test', 'record_blistering'],
            'secondary_packing' => ['cartoning_setup'],
        ] as $scene => $slugs) {
            foreach ($slugs as $slug) {
                $cases["$scene/$slug"] = [$scene, $slug];
            }
        }
        return $cases;
    }

    #[DataProvider('openActivities')]
    public function test_activity_deduplicates_resumes_and_cannot_mutate_final_session(string $sceneSlug, string $slug): void
    {
        // TestCase guard runs before RefreshDatabase: only SQLite :memory: is permitted.
        $user = User::factory()->create(['role' => User::ROLE_STUDENT, 'status' => User::STATUS_ACTIVE]);
        $module = TrainingModule::factory()->create(['slug' => $sceneSlug]);
        $definitions = (new ReflectionMethod(SceneSeeder::class, 'getSceneData'))
            ->invoke(new SceneSeeder(), $module->id, $module->id);
        $definition = collect($definitions)->firstWhere('slug', $sceneSlug);
        $steps = $definition['steps'];
        unset($definition['steps']);
        $scene = Scene::create($definition);
        foreach ($steps as $step) {
            $scene->steps()->create($step);
        }

        // Disposable assessment evidence is computed by the existing service, never assigned a PASS.
        $fixtureUser = $user;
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
        $configuration = app(\App\Services\ProductionPathService::class)->scene($scene->canonicalSlug());
        $explicitPrevious = $scene->required_previous_scene_id ? Scene::findOrFail($scene->required_previous_scene_id) : null;
        foreach (array_unique(array_filter([$configuration['previous_slug'] ?? null, $explicitPrevious?->slug])) as $previousSlug) {
            $previousModule = TrainingModule::firstOrCreate(['slug' => $previousSlug], ['title' => 'Synthetic predecessor', 'is_active' => true]);
            $completeSyntheticAssessment($previousModule, 'posttest', true);
        }
        $decision = app(\App\Services\LearningReadinessService::class)->vrEntryDecision($user, $scene);
        $this->assertTrue($decision['allowed']);
        $this->assertTrue($decision['pretest_completed']);
        $this->assertFalse($decision['pretest_passed']);
        $this->assertSame('student', $decision['access_mode']);
        $rule = app(VrSessionIntegrityService::class)->captureRule($scene);
        $session = VrSession::create($rule + [
            'user_id' => $user->id, 'training_module_id' => $module->id,
            'scene_id' => $scene->id, 'platform' => 'webxr', 'session_status' => 'playing',
            'started_at' => now()->subMinute(), 'progress_percentage' => 0,
        ]);
        $this->actingAs($user);
        $base = "/api/v1/vr/webxr/sessions/{$session->id}";
        $required = $session->completion_rule_snapshot['required_step_slugs'];
        $this->assertContains($slug, $required);

        // A generic event with the exact slug/score cannot substitute for dedicated evidence.
        $this->postJson("$base/events", ['event_type' => 'step_completed',
            'event_category' => 'step_complete', 'timestamp' => now()->toIso8601String(),
            'payload' => ['step_slug' => $slug, 'score' => 100, 'completed' => true]])->assertCreated();
        $this->assertDatabaseCount('vr_step_completions', 0);
        $this->assertEquals(0, $session->fresh()->progress_percentage);

        $first = $this->postJson("$base/step-complete", ['step_slug' => $slug, 'score' => 0, 'time_seconds' => 0])
            ->assertCreated()->json('data.completion_id');
        $before = $session->stepCompletions()->firstOrFail()->getAttributes();
        $this->travel(1)->minutes();
        $this->postJson("$base/step-complete", ['step_slug' => $slug, 'score' => 100, 'time_seconds' => 999])
            ->assertCreated()->assertJsonPath('data.completion_id', $first)->assertJsonPath('data.client_score', 0);
        $this->assertSame($before, $session->stepCompletions()->firstOrFail()->getAttributes());
        $this->assertDatabaseCount('vr_step_completions', 1);
        foreach (['/api/v1/vr/webxr/sessions/current', '/api/v1/vr/sessions/current'] as $current) {
            $this->getJson($current)->assertOk()->assertJsonPath('data.completed_steps', [$slug])
                ->assertJsonPath('data.resumable', true);
        }
        $this->postJson("$base/finish", ['steps_completed' => 999, 'total_score' => 100])
            ->assertUnprocessable()->assertJsonPath('errors.code', 'vr_required_steps_incomplete');

        foreach (array_diff($required, [$slug]) as $remaining) {
            $this->postJson("$base/step-complete", ['step_slug' => $remaining, 'time_seconds' => 0])->assertCreated();
        }
        $result = $this->postJson("$base/finish", ['total_score' => 100])->assertOk()
            ->assertJsonPath('data.completion_verified', true)->assertJsonPath('data.total_score', null)
            ->assertJsonPath('data.completed_required_count', count($required))->json('data');
        $final = $session->fresh()->getAttributes();
        $this->postJson("$base/step-complete", ['step_slug' => $slug])->assertUnprocessable();
        $this->postJson("$base/events", ['event_type' => 'late', 'timestamp' => now()->toIso8601String()])->assertUnprocessable();
        $this->assertSame($final, $session->fresh()->getAttributes());
        $this->assertDatabaseCount('vr_step_completions', count($required));
        $this->assertSame($result, $this->postJson("$base/finish", [])->assertOk()->json('data'));
    }
}
