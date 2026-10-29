<?php

namespace Tests\Feature\Api\V1\Vr;

use App\Models\Scene;
use App\Models\TrainingModule;
use App\Models\User;
use App\Models\UserTrainingProgress;
use App\Models\VrDevice;
use App\Models\VrSession;
use App\Services\VrSessionIntegrityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class VrSessionIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private TrainingModule $module;
    private Scene $scene;
    private VrSession $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => User::ROLE_STUDENT, 'status' => User::STATUS_ACTIVE]);
        $this->module = TrainingModule::factory()->create(['slug' => 'integrity-scene']);
        $this->scene = Scene::create(['training_module_id' => $this->module->id, 'slug' => 'integrity-scene', 'title' => 'Synthetic scene']);
        foreach (['step-one', 'step-two'] as $i => $slug) {
            $this->scene->steps()->create(['slug' => $slug, 'title' => 'Synthetic step', 'order_index' => $i, 'is_required' => true]);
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
        $completeSyntheticAssessment($this->module, 'pretest', false);
        $decision = app(\App\Services\LearningReadinessService::class)->vrEntryDecision($this->user, $this->scene);
        $this->assertTrue($decision['allowed']);
        $this->assertTrue($decision['pretest_completed']);
        $this->assertFalse($decision['pretest_passed']);
        $this->assertSame('student', $decision['access_mode']);
        // This existing report case changes the scene to warehouse; prepare its real predecessor authority.
        if ($this->name() === 'test_report_does_not_promote_client_score_when_official_score_is_unavailable') {
            $previousSlug = app(\App\Services\ProductionPathService::class)->previousSlug('warehouse');
            $this->assertNotNull($previousSlug);
            $previousModule = TrainingModule::factory()->create(['slug' => $previousSlug, 'is_active' => true]);
            $completeSyntheticAssessment($previousModule, 'posttest', true);
        }
        $this->session = VrSession::create(app(VrSessionIntegrityService::class)->captureRule($this->scene) + [
            'user_id' => $this->user->id, 'training_module_id' => $this->module->id,
            'scene_id' => $this->scene->id, 'platform' => 'webxr', 'session_status' => 'playing',
            'started_at' => now()->subMinute(), 'progress_percentage' => 0,
        ]);
        $this->actingAs($this->user);
    }

    private function step(string $slug = 'step-one', int $score = 0)
    {
        return $this->postJson("/api/v1/vr/webxr/sessions/{$this->session->id}/step-complete", [
            'step_slug' => $slug, 'score' => $score, 'time_seconds' => 0,
        ]);
    }

    private function finish(array $extra = [])
    {
        return $this->postJson("/api/v1/vr/webxr/sessions/{$this->session->id}/finish", $extra + [
            'total_score' => 0, 'duration_seconds' => 0, 'steps_completed' => 0, 'total_steps' => 0,
        ]);
    }

    private function completeEvidence(): void
    {
        $this->step()->assertCreated();
        $this->step('step-two')->assertCreated();
    }

    private function assertStillLocked(): void
    {
        $this->assertSame('playing', $this->session->fresh()->session_status);
        $this->assertNull($this->session->fresh()->completed_at);
        $this->assertNull($this->session->fresh()->completion_facts_json);
        $this->assertDatabaseHas('user_training_progress', ['user_id' => $this->user->id, 'post_test_status' => 'locked']);
    }

    public function test_foreign_step_is_rejected_without_evidence(): void
    {
        $other = Scene::create(['training_module_id' => $this->module->id, 'slug' => 'other', 'title' => 'Other']);
        $other->steps()->create(['slug' => 'foreign-step', 'title' => 'Foreign']);
        $this->step('foreign-step')->assertUnprocessable()->assertJsonPath('errors.code', 'vr_foreign_step');
        $this->assertDatabaseCount('vr_step_completions', 0);
        $this->assertDatabaseCount('vr_session_events', 0);
    }

    public function test_repeated_step_preserves_first_evidence_and_unique_progress(): void
    {
        $first = $this->step()->assertCreated()->assertJsonPath('data.progress_percentage', 50)->json('data.completion_id');
        $before = $this->session->stepCompletions()->first()->getAttributes();
        $this->travel(2)->minutes();
        $this->step('step-one', 100)->assertCreated()->assertJsonPath('data.completion_id', $first)
            ->assertJsonPath('data.progress_percentage', 50)->assertJsonPath('data.client_score', 0);
        $this->assertSame($before, $this->session->stepCompletions()->first()->getAttributes());
        $this->assertDatabaseCount('vr_step_completions', 1);
        $this->assertDatabaseCount('vr_session_events', 1);
    }

    public function test_incomplete_evidence_cannot_complete_or_unlock_posttest(): void
    {
        $this->step()->assertCreated();
        $this->finish()->assertUnprocessable()->assertJsonPath('errors.required_count', 2)
            ->assertJsonPath('errors.completed_required_count', 1)->assertJsonPath('errors.missing_required_steps', ['step-two']);
        $this->assertStillLocked();
    }

    public function test_forged_client_completion_does_not_override_server_facts(): void
    {
        $this->finish(['steps_completed' => 999, 'total_steps' => 1, 'total_score' => 100,
            'completion_summary' => ['completed' => true, 'required_count' => 0, 'completed_steps' => ['step-one', 'step-two']]])
            ->assertUnprocessable()->assertJsonPath('errors.completed_required_count', 0);
        $this->assertStillLocked();
    }

    public function test_all_required_steps_finalize_and_unlock_only_on_finish(): void
    {
        \App\Models\Assessment::create([
            'module_id' => $this->module->id, 'type' => \App\Enums\AssessmentType::POSTTEST->value,
            'title' => 'Synthetic posttest', 'status' => \App\Enums\AssessmentStatus::ACTIVE->value,
            'number_of_questions_to_take' => 1, 'passing_score' => 80, 'time_limit_minutes' => 15,
        ]);
        $readiness = app(\App\Services\LearningReadinessService::class);
        $this->completeEvidence();
        $this->assertStillLocked();
        $this->assertFalse($readiness->forModule($this->user, $this->module)['can_take_posttest']);
        $this->finish()->assertOk()->assertJsonPath('data.completion_verified', true)
            ->assertJsonPath('data.required_count', 2)->assertJsonPath('data.completed_required_count', 2)
            ->assertJsonPath('data.missing_required_steps', []);
        $this->assertSame('completed', $this->session->fresh()->session_status);
        $this->assertTrue($readiness->forModule($this->user, $this->module)['can_take_posttest']);
        $this->assertDatabaseHas('user_training_progress', ['user_id' => $this->user->id, 'vr_status' => 'completed', 'post_test_status' => 'available']);
    }

    public function test_zero_is_preserved_as_telemetry_and_never_becomes_official_100(): void
    {
        $this->completeEvidence();
        $this->finish()->assertOk()->assertJsonPath('data.total_score', null)->assertJsonPath('data.rank', null)
            ->assertJsonPath('data.score_provenance', VrSessionIntegrityService::SCORE_PROVENANCE);
        $session = $this->session->fresh();
        $this->assertNull($session->total_score);
        $this->assertSame(0, $session->summary_json['client_completion_telemetry']['total_score']);
        $this->assertEquals(0, $session->stepCompletions()->sum('score'));
        $this->assertDatabaseCount('session_analytics', 0);
    }

    public function test_repeated_and_conflicting_finish_return_exact_same_result(): void
    {
        $this->completeEvidence();
        $result = $this->finish()->assertOk()->json('data');
        $before = $this->session->fresh()->getAttributes();
        $progress = UserTrainingProgress::first()->getAttributes();
        $this->travel(3)->minutes();
        $this->assertSame($result, $this->finish()->assertOk()->json('data'));
        $this->assertSame($result, $this->finish(['total_score' => 100, 'completion_summary' => ['replacement' => true]])->assertOk()->json('data'));
        $this->assertSame($before, $this->session->fresh()->getAttributes());
        $this->assertSame($progress, UserTrainingProgress::first()->getAttributes());
        $this->assertDatabaseCount('vr_step_completions', 2);
        $this->assertDatabaseCount('vr_session_events', 2);
        $this->assertDatabaseCount('session_analytics', 0);
    }

    public function test_final_webxr_session_rejects_steps_mistakes_and_events(): void
    {
        $this->completeEvidence(); $this->finish()->assertOk();
        $before = $this->session->fresh()->getAttributes();
        $this->step()->assertUnprocessable();
        $base = "/api/v1/vr/webxr/sessions/{$this->session->id}";
        $this->postJson("$base/mistakes", ['mistake_type' => 'mistake', 'timestamp' => now()->toIso8601String()])->assertUnprocessable();
        $this->postJson("$base/events", ['event_type' => 'event', 'timestamp' => now()->toIso8601String()])->assertUnprocessable();
        $this->assertSame($before, $this->session->fresh()->getAttributes());
        $this->assertDatabaseCount('vr_session_events', 2);
    }

    public function test_failure_after_journey_write_rolls_back_entire_finalization(): void
    {
        $this->completeEvidence();
        $this->app->instance(VrSessionIntegrityService::class, new class extends VrSessionIntegrityService {
            protected function syncJourney(VrSession $session, Scene $scene): void
            {
                parent::syncJourney($session, $scene);
                throw new \RuntimeException('Synthetic transaction failure');
            }
        });
        $this->finish()->assertStatus(500);
        $this->assertStillLocked();
        $this->assertDatabaseCount('vr_step_completions', 2);
    }

    public function test_wrong_user_cannot_write_or_finish(): void
    {
        $this->actingAs(User::factory()->create());
        $this->step()->assertForbidden(); $this->finish()->assertForbidden();
        $this->assertDatabaseCount('vr_step_completions', 0);
    }

    private function headset(): array
    {
        $token = 'synthetic-phvr-002-test-only';
        $device = VrDevice::factory()->create([
            'user_id' => $this->user->id, 'status' => 'active', 'device_token_hash' => Hash::make($token),
        ]);
        $this->session->update(['device_id' => $device->id, 'platform' => 'quest']);
        $this->withHeaders(['X-VR-Headset-ID' => $device->headset_identifier]);
        return ['device_access_token' => $token];
    }

    public function test_headset_uses_same_required_step_verifier_and_idempotent_finish(): void
    {
        $input = $this->headset();
        $base = "/api/v1/vr/headset/sessions/{$this->session->id}";
        $this->postJson("$base/complete", $input + ['final_progress' => 100])->assertUnprocessable()
            ->assertJsonPath('errors.missing_required_steps', ['step-one', 'step-two']);
        $this->assertStillLocked();
        foreach (['step-one', 'step-two'] as $slug) {
            $this->postJson("$base/step-complete", $input + ['step_slug' => $slug, 'time_seconds' => 0, 'score' => 0])->assertCreated();
        }
        $result = $this->postJson("$base/complete", $input)->assertOk()->assertJsonPath('data.total_score', null)
            ->assertJsonPath('data.completion_verified', true)->json('data');
        $this->assertSame($result, $this->postJson("$base/complete", $input + ['completion_summary' => ['score' => 100]])->assertOk()->json('data'));
        $this->assertArrayNotHasKey('device_access_token', $this->session->fresh()->summary_json['client_completion_telemetry']);
    }

    public function test_device_and_device_owner_mismatch_are_rejected(): void
    {
        $input = $this->headset();
        $base = "/api/v1/vr/headset/sessions/{$this->session->id}";
        $this->session->update(['device_id' => null]);
        $this->postJson("$base/complete", $input)->assertForbidden();
        $this->session->update(['device_id' => VrDevice::first()->id, 'user_id' => User::factory()->create()->id]);
        $this->postJson("$base/step-complete", $input + ['step_slug' => 'step-one', 'time_seconds' => 0])->assertForbidden();
        $this->postJson("$base/complete", $input)->assertForbidden();
        $this->assertDatabaseCount('vr_step_completions', 0);
    }

    public function test_headset_progress_is_telemetry_and_final_hint_cannot_write(): void
    {
        $input = $this->headset();
        $base = "/api/v1/vr/headset/sessions/{$this->session->id}";
        $this->putJson("$base/progress", $input + ['progress_percentage' => 100])->assertOk()->assertJsonPath('data.progress_percentage', 0);
        $this->session->update(['session_status' => 'completed', 'completed_at' => now()]);
        $before = $this->session->fresh()->getAttributes();
        $this->postJson("$base/hint-logs", $input + ['hint_type' => 'guide', 'trigger_reason' => 'test',
            'related_step' => 'step-one', 'displayed_text' => 'Synthetic hint', 'displayed_at' => now()->toIso8601String()])->assertUnprocessable();
        $this->postJson("$base/events", $input + ['event_type' => 'test', 'event_timestamp' => now()->toIso8601String()])->assertUnprocessable();
        $this->postJson("$base/stage-results", $input + ['stage_name' => 'test', 'passed' => true, 'submitted_at' => now()->toIso8601String()])->assertUnprocessable();
        $this->postJson("$base/quiz-events", $input + ['event_type' => 'quiz_completed', 'event_timestamp' => now()->toIso8601String(), 'event_payload' => ['quiz_id' => 'test']])->assertUnprocessable();
        $this->assertSame($before, $this->session->fresh()->getAttributes());
        $this->assertDatabaseCount('vr_session_hints', 0);
        $this->assertDatabaseCount('vr_session_stage_results', 0);
    }

    public function test_current_restores_unique_accepted_steps_without_completing(): void
    {
        $this->step()->assertCreated(); $this->finish()->assertUnprocessable();
        $this->getJson('/api/v1/vr/webxr/sessions/current')->assertOk()
            ->assertJsonPath('data.session_id', $this->session->id)->assertJsonPath('data.status', 'playing')
            ->assertJsonPath('data.completed_steps', ['step-one'])->assertJsonPath('data.completion_verified', false);
    }

    public function test_legacy_duplicates_preserved_and_do_not_count_as_missing_steps(): void
    {
        $this->step()->assertCreated();
        $legacy = $this->session->stepCompletions()->first()->replicate(); $legacy->save();
        $before = $legacy->fresh()->getAttributes();
        $this->finish()->assertUnprocessable()->assertJsonPath('errors.completed_required_count', 1);
        $this->step('step-two')->assertCreated();
        $this->finish()->assertOk()->assertJsonPath('data.completed_required_count', 2);
        $this->assertDatabaseCount('vr_step_completions', 3);
        $this->assertEquals($before, $legacy->fresh()->getAttributes());
    }

    public function test_zero_required_steps_fail_closed(): void
    {
        $this->scene->steps()->update(['is_required' => false]);
        $this->session->update(app(VrSessionIntegrityService::class)->captureRule($this->scene));
        $this->finish()->assertUnprocessable()->assertJsonPath('errors.code', 'vr_required_steps_unconfigured')
            ->assertJsonPath('errors.required_count', 0);
        $this->assertStillLocked();
    }

    public function test_mismatched_scene_module_is_rejected(): void
    {
        $this->session->update(['training_module_id' => TrainingModule::factory()->create()->id]);
        $before = $this->session->fresh()->getAttributes();
        $this->step()->assertForbidden()->assertJsonPath('message', 'Session mutation is not authorized.')->assertJsonPath('errors', []);
        $this->finish()->assertForbidden()->assertJsonPath('message', 'Session mutation is not authorized.');
        $this->assertSame($before, $this->session->fresh()->getAttributes());
        $this->assertDatabaseCount('vr_session_events', 0);
        $this->assertDatabaseCount('vr_step_completions', 0);
    }

    public function test_interrupted_or_legacy_final_session_is_not_reclassified(): void
    {
        foreach (['interrupted', 'completed'] as $status) {
            $this->session->update(['session_status' => $status]);
            $before = $this->session->fresh()->getAttributes();
            $this->finish()->assertUnprocessable(); $this->step()->assertUnprocessable();
            $this->assertSame($before, $this->session->fresh()->getAttributes());
        }
    }

    public function test_legacy_active_headset_without_rule_is_not_repaired(): void
    {
        $input = $this->headset();
        $this->session->update(['scene_id' => null, 'completion_rule_snapshot' => null, 'completion_rule_hash' => null, 'completion_rule_captured_at' => null]);
        $before = $this->session->fresh()->getAttributes();
        $other = Scene::create(['training_module_id' => $this->module->id, 'slug' => 'ambiguous', 'title' => 'Ambiguous']);
        $url = "/api/v1/vr/headset/sessions/{$this->session->id}/step-complete";
        $this->postJson($url, $input + ['step_slug' => 'step-one', 'time_seconds' => 0])->assertForbidden()->assertJsonPath('message', 'Session mutation is not authorized.');
        $this->assertNull($this->session->fresh()->scene_id);
        $other->update(['is_active' => false]);
        $this->postJson($url, $input + ['step_slug' => 'step-one', 'time_seconds' => 0])->assertForbidden()->assertJsonPath('message', 'Session mutation is not authorized.');
        $this->assertNull($this->session->fresh()->scene_id);
            $this->assertSame($before, $this->session->fresh()->getAttributes());
        $this->assertDatabaseCount('vr_step_completions', 0);
        $this->assertDatabaseCount('vr_session_events', 0);
    }

    public function test_foreign_mistake_and_hint_steps_are_rejected(): void
    {
        $this->postJson("/api/v1/vr/webxr/sessions/{$this->session->id}/mistakes", [
            'mistake_type' => 'test', 'step_slug' => 'foreign', 'timestamp' => now()->toIso8601String(),
        ])->assertUnprocessable();
        $input = $this->headset();
        $this->postJson("/api/v1/vr/headset/sessions/{$this->session->id}/hint-logs", $input + [
            'hint_type' => 'guide', 'trigger_reason' => 'test', 'related_step' => 'foreign',
            'displayed_text' => 'Synthetic hint', 'displayed_at' => now()->toIso8601String(),
        ])->assertUnprocessable();
        $this->assertDatabaseCount('vr_session_events', 0);
        $this->assertDatabaseCount('vr_session_hints', 0);
    }

    public function test_optional_or_foreign_legacy_rows_cannot_substitute_for_required_steps(): void
    {
        $optional = $this->scene->steps()->create(['slug' => 'optional', 'title' => 'Optional', 'is_required' => false]);
        $this->session->update(app(VrSessionIntegrityService::class)->captureRule($this->scene));
        $this->step($optional->slug)->assertCreated()->assertJsonPath('data.progress_percentage', 0);
        $other = Scene::create(['training_module_id' => $this->module->id, 'slug' => 'other', 'title' => 'Other']);
        $foreign = $other->steps()->create(['slug' => 'foreign', 'title' => 'Foreign', 'is_required' => true]);
        $legacy = $this->session->stepCompletions()->create(['scene_step_id' => $foreign->id, 'completed_at' => now(), 'score' => 100]);
        $this->finish()->assertUnprocessable()->assertJsonPath('errors.completed_required_count', 0);
        $this->assertNotNull($legacy->fresh());
        $this->assertStillLocked();
    }

    public function test_headset_start_binds_explicit_scene_and_rejects_ambiguous_configuration(): void
    {
        $this->user->update(['can_bypass_prerequisites' => true]);
        $input = $this->headset();
        Scene::create(['training_module_id' => $this->module->id, 'slug' => 'second', 'title' => 'Second']);
        $this->postJson('/api/v1/vr/headset/sessions/start', $input + ['training_module_id' => $this->module->id])
            ->assertUnprocessable();
        $this->assertSame('playing', $this->session->fresh()->session_status);
        $result = $this->postJson('/api/v1/vr/headset/sessions/start', $input + [
            'training_module_id' => $this->module->id, 'scene_slug' => $this->scene->slug,
        ])->assertOk();
        $this->assertDatabaseHas('vr_sessions', ['id' => $result->json('data.session_id'), 'scene_id' => $this->scene->id]);
    }

    public function test_report_does_not_promote_client_score_when_official_score_is_unavailable(): void
    {
        $this->module->update(['slug' => 'warehouse']);
        $this->scene->update(['slug' => 'warehouse']);
        $this->session->update(['summary_json' => ['completion_summary' => ['score' => 100]]]);
        $this->completeEvidence();
        $this->finish(['completion_summary' => ['score' => 100, 'visited_hotspots' => ['synthetic']]])->assertOk();
        $response = $this->getJson('/api/v1/vr/reports/production-path')->assertOk()->assertJsonPath('data.average_score', null);
        $warehouse = collect($response->json('data.scene_results'))->firstWhere('scene_slug', 'warehouse');
        $this->assertNull($warehouse['score']);
        $this->assertTrue($warehouse['completion_verified']);
        $this->assertSame(VrSessionIntegrityService::SCORE_PROVENANCE, $warehouse['score_provenance']);
        $this->assertSame('client_telemetry', $warehouse['summary_provenance']);
    }
}
