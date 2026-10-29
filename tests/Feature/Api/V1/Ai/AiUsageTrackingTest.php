<?php

namespace Tests\Feature\Api\V1\Ai;

use App\Models\User;
use App\Models\PharmaiConversation;
use App\Models\VrSession;
use App\Models\AiUsageLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiUsageTrackingTest extends TestCase
{
    use RefreshDatabase { refreshDatabase as private refreshDatabaseWithOuterTransaction; }

    public function refreshDatabase(): void
    {
        $target = in_array($this->name(), ['it_logs_usage_when_generating_vr_feedback'], true);
        if ($target) {
            // TestDatabaseGuard has already run. This fresh memory connection is not the trait's cached PDO.
            $this->assertSame('sqlite', \Illuminate\Support\Facades\DB::connection()->getDriverName());
            $this->assertSame(':memory:', \Illuminate\Support\Facades\DB::connection()->getDatabaseName());
            $this->assertSame(0, \Illuminate\Support\Facades\DB::transactionLevel());
            $this->assertSame(0, (int) \Illuminate\Support\Facades\DB::scalar("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'"));
            $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
            $this->assertSame(0, \Illuminate\Support\Facades\DB::transactionLevel());
        } else {
            $this->refreshDatabaseWithOuterTransaction();
        }
        if ($receiptDirectory = getenv('PHVR_G2_AMENDMENT_RECEIPTS')) {
            $identity = static::class.'::'.$this->name();
            file_put_contents($receiptDirectory.'/isolation-'.hash('sha256', $identity).'.json', json_encode([
                'case' => $identity, 'target' => $target,
                'mode' => $target ? 'fresh_memory_migration_up_only' : 'original_RefreshDatabase',
                'driver' => \Illuminate\Support\Facades\DB::connection()->getDriverName(),
                'database' => \Illuminate\Support\Facades\DB::connection()->getDatabaseName(),
                'transaction_level' => \Illuminate\Support\Facades\DB::transactionLevel(),
            ], JSON_PRETTY_PRINT));
        }
    }

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    /** @test */
    public function it_logs_usage_when_sending_app_chat_message()
    {
        $conversation = PharmaiConversation::factory()->create(['user_id' => $this->user->id]);

        $response = $this->actingAs($this->user)
            ->postJson("/api/v1/ai/conversations/{$conversation->id}/messages", [
                'message' => 'Tell me more about GMP'
            ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('ai_usage_logs', [
            'user_id' => $this->user->id,
            'interaction_type' => 'app_chat',
            'conversation_id' => $conversation->id,
            'provider_name' => 'mock'
        ]);

        $log = AiUsageLog::first();
        $this->assertNotNull($log->latency_ms);
    }

    /** @test */
    public function it_logs_usage_when_generating_vr_feedback()
    {
        // Positive learner-bearer WebXR oracle; a headset may host its browser.
        // This is NOT paired-native Quest/device-token authentication or device E2E.
        $this->user->update(['role' => User::ROLE_STUDENT, 'status' => User::STATUS_ACTIVE, 'can_bypass_prerequisites' => false]);
        $module = \App\Models\TrainingModule::factory()->create(['slug' => 'sterile-area', 'is_active' => true]);
        $scene = \App\Models\Scene::create([
            'training_module_id' => $module->id, 'slug' => $module->slug,
            'title' => 'Synthetic authorization scene', 'is_active' => true,
        ]);
        $scene->steps()->create(['slug' => 'synthetic-observe', 'title' => 'Synthetic observation', 'is_required' => true, 'max_score' => 0]);
        $this->assertNull(app(\App\Services\ProductionPathService::class)->scene($scene->canonicalSlug()));
        $assessment = \App\Models\Assessment::create([
            'module_id' => $module->id, 'type' => 'pretest', 'title' => 'Synthetic prerequisite',
            'status' => 'active', 'number_of_questions_to_take' => 1, 'passing_score' => 80, 'time_limit_minutes' => 15,
        ]);
        $question = \App\Models\QuestionBankItem::create([
            'module_id' => $module->id, 'question_text' => 'Synthetic protocol: A',
            'usage_scope' => 'both', 'difficulty' => 'medium', 'is_active' => true,
        ]);
        foreach (['A', 'B'] as $index => $key) {
            $question->options()->create(['option_key' => $key, 'option_text' => 'Synthetic '.$key,
                'is_correct' => $key === 'A', 'sort_order' => $index + 1]);
        }
        $service = app(\App\Services\AssessmentService::class);
        $attempt = $service->startAttempt($this->user->id, $assessment);
        $snapshot = $attempt->questionSnapshots->first();
        $attempt = $service->submitAttempt($attempt, [[
            'question_id' => $snapshot->original_question_id,
            'option_id' => collect($snapshot->options_json)->firstWhere('is_correct', false)['id'],
        ]]);
        $this->assertNotNull($attempt->completed_at);
        $this->assertSame(0, $attempt->score);
        $this->assertFalse((bool) $attempt->passed);
        $decision = app(\App\Services\LearningReadinessService::class)->vrEntryDecision($this->user, $scene);
        $this->assertTrue($decision['allowed']);
        $this->assertTrue($decision['pretest_completed']);
        $this->assertFalse($decision['pretest_passed']);
        $this->assertSame('student', $decision['access_mode']);
        $issued = $this->user->createToken('synthetic-g2-historical');
        $bearer = $issued->plainTextToken;
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $issued->accessToken->id, 'tokenable_id' => $this->user->id]);
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $started = $this->withToken($bearer)->postJson('/api/v1/vr/webxr/sessions/start', ['scene_slug' => $scene->slug])->assertCreated();
        $session = VrSession::findOrFail($started->json('data.session_id'));
        $this->assertSame('webxr', $session->platform);
        $this->assertNull($session->device_id);
        $this->assertNotEmpty(app(\App\Services\VrSessionIntegrityService::class)->ruleFor($session, $scene));
        $this->assertDatabaseCount('vr_ai_interactions', 0);
        $this->assertDatabaseCount('ai_usage_logs', 0);
        $this->assertInstanceOf(\App\Services\Ai\Providers\MockAiProvider::class, app(\App\Services\Ai\Providers\AiProviderInterface::class));
        $this->assertSame(0, \Illuminate\Support\Facades\DB::transactionLevel());

        $response = $this->withToken($bearer)
            ->postJson("/api/v1/vr/ai/feedback", [
                'session_id' => $session->id,
                'event_type' => 'sterile_breach',
                'event' => ['item' => 'table'],
                'module_slug' => 'sterile-area'
            ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('ai_usage_logs', [
            'user_id' => $this->user->id,
            'interaction_type' => 'vr_feedback',
            'vr_session_id' => $session->id,
            'domain_mode' => 'session_evaluator'
        ]);
        
        $log = AiUsageLog::where('interaction_type', 'vr_feedback')->first();
        $this->assertEquals(true, ($log->metadata['is_voice'] ?? false));
        $this->assertSame(0, \Illuminate\Support\Facades\DB::transactionLevel());
    }
}
