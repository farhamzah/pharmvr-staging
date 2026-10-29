<?php

namespace Tests\Feature\Api\V1\Analytics;

use App\Models\User;
use App\Models\VrDevice;
use App\Models\VrSession;
use App\Models\TrainingModule;
use App\Models\SessionAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use Carbon\Carbon;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected $user;
    protected $device;
    protected $module;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->device = VrDevice::create([
            'user_id' => $this->user->id,
            'headset_identifier' => 'QUEST-ANALYTICS-TEST',
            'device_token_hash' => Hash::make('token'),
            'status' => 'active',
        ]);
        $this->module = TrainingModule::create([
            'title' => 'Dispensing Operation',
            'slug' => 'dispensing',
            'description' => 'Test',
            'is_active' => true,
        ]);
    }

    /** @test */
    public function verified_completion_does_not_generate_heuristic_scores_or_score_based_side_effects()
    {
        $this->user->update(['role' => User::ROLE_STUDENT, 'status' => User::STATUS_ACTIVE]);
        $scene = \App\Models\Scene::create([
            'training_module_id' => $this->module->id, 'slug' => 'dispensing', 'title' => 'Synthetic scene',
        ]);
        $scene->steps()->create(['slug' => 'synthetic-step', 'title' => 'Synthetic step', 'is_required' => true]);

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
        $decision = app(\App\Services\LearningReadinessService::class)->vrEntryDecision($this->user, $scene);
        $this->assertTrue($decision['allowed']);
        $this->assertTrue($decision['pretest_completed']);
        $this->assertFalse($decision['pretest_passed']);
        $this->assertSame('student', $decision['access_mode']);
        $session = VrSession::create(app(\App\Services\VrSessionIntegrityService::class)->captureRule($scene) + ['scene_id' => $scene->id] + [
            'user_id' => $this->user->id,
            'device_id' => $this->device->id, 'platform' => 'quest',
            'training_module_id' => $this->module->id,
            'session_status' => 'playing',
            'started_at' => Carbon::now()->subMinutes(10),
        ]);

        $this->postJson("/api/v1/vr/headset/sessions/{$session->id}/step-complete", [
            'device_access_token' => 'token', 'step_slug' => 'synthetic-step', 'time_seconds' => 0, 'score' => 0,
        ])->assertCreated();

        // Mock some events
        $session->events()->create([
            'user_id' => $this->user->id,
            'device_id' => $this->device->id,
            'training_module_id' => $this->module->id,
            'event_type' => 'sterile_breach',
            'event_timestamp' => now(),
            'event_payload' => []
        ]);

        $response = $this->postJson("/api/v1/vr/headset/sessions/{$session->id}/complete", [
            'device_access_token' => 'token',
            'final_step' => 'Done',
            'final_progress' => 100,
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.completion_verified', true)->assertJsonPath('data.total_score', null);
        // The old completion hook invented a weighted accuracy/speed score and fed
        // it to awards/AI. PHVR-002 stores official facts without manufacturing it.
        $this->assertDatabaseMissing('session_analytics', ['vr_session_id' => $session->id]);
        $this->assertDatabaseMissing('user_achievements', ['user_id' => $this->user->id]);
        $this->assertDatabaseHas('vr_session_events', ['vr_session_id' => $session->id, 'event_type' => 'sterile_breach']);
    }

    /** @test */
    public function a_user_can_view_analytics_overview()
    {
        // 1. Create a dummy analytic record
        $session = VrSession::create([
            'user_id' => $this->user->id,
            'device_id' => $this->device->id,
            'training_module_id' => $this->module->id,
            'session_status' => 'completed',
        ]);
        
        SessionAnalytics::create([
            'vr_session_id' => $session->id,
            'total_score' => 85,
            'accuracy_score' => 90,
            'speed_score' => 80,
            'breach_count' => 1,
            'duration_seconds' => 600,
            'completed_steps' => 5,
            'total_steps' => 5,
        ]);

        $response = $this->actingAs($this->user)->getJson('/api/v1/analytics/overview');

        $response->assertStatus(200)
            ->assertJsonPath('data.summary.total_sessions', 1)
            ->assertJsonPath('data.summary.average_score', 85);
    }

    /** @test */
    public function a_user_can_view_achievements()
    {
        $this->user->achievements()->create([
            'achievement_slug' => 'pioner',
            'earned_at' => now(),
        ]);

        $response = $this->actingAs($this->user)->getJson('/api/v1/analytics/achievements');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.achievement_slug', 'pioner');
    }
}
