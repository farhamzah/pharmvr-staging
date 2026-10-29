<?php

namespace Tests\Feature\Api\V1\Ai;

use App\Models\User;
use App\Models\PharmaiConversation;
use App\Models\VrDevice;
use App\Models\VrSession;
use App\Models\TrainingModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PharmAiTest extends TestCase
{
    use RefreshDatabase { refreshDatabase as private refreshDatabaseWithOuterTransaction; }

    public function refreshDatabase(): void
    {
        $target = in_array($this->name(), ['headset_can_trigger_ai_hint_generation', 'headset_can_trigger_ai_reminder_generation', 'headset_can_trigger_ai_feedback_generation'], true);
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

    protected $user;
    protected $module;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->module = TrainingModule::create([
            'title' => 'GMP sterile production',
            'slug' => 'gmp-sterile',
            'description' => 'Test module',
            'is_active' => true,
        ]);
    }

    /** @test */
    public function a_user_can_create_and_list_conversations()
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/ai/conversations', [
            'title' => 'CPOB Basics'
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.title', 'CPOB Basics');

        $listResponse = $this->actingAs($this->user)->getJson('/api/v1/ai/conversations');
        $listResponse->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    /** @test */
    public function a_user_can_send_a_message_and_get_mock_ai_response()
    {
        $conversation = PharmaiConversation::create([
            'user_id' => $this->user->id,
            'title' => 'Auditing Prep'
        ]);

        $response = $this->actingAs($this->user)->postJson("/api/v1/ai/conversations/{$conversation->id}/messages", [
            'message' => 'Apa itu CPOB?'
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.role', 'assistant');

        $this->assertDatabaseHas('pharmai_messages', [
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'Apa itu CPOB?'
        ]);

        $this->assertDatabaseHas('pharmai_messages', [
            'conversation_id' => $conversation->id,
            'role' => 'assistant'
        ]);
    }

    /** @test */
    public function ai_enforces_domain_restriction_mock()
    {
        $conversation = PharmaiConversation::create([
            'user_id' => $this->user->id,
            'title' => 'Offtopic Test'
        ]);

        $response = $this->actingAs($this->user)->postJson("/api/v1/ai/conversations/{$conversation->id}/messages", [
            'message' => 'Siapa pemeran utama film Iron Man?'
        ]);

        $response->assertStatus(200);
        $this->assertStringContainsString('Maaf, saya hanya dapat membantu', $response->json('data.content'));
    }

    /** @test */
    public function headset_can_trigger_ai_hint_generation()
    {
        // Positive learner-bearer WebXR oracle; a headset may host its browser.
        // This is NOT paired-native Quest/device-token authentication or device E2E.
        $this->user->update(['role' => User::ROLE_STUDENT, 'status' => User::STATUS_ACTIVE, 'can_bypass_prerequisites' => false]);
        $module = $this->module;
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

        $response = $this->withToken($bearer)->postJson('/api/v1/vr/ai/hint', [
            'session_id' => $session->id,
            'module_slug' => 'gmp-sterile',
            'current_step' => 'gowning',
            'progress_percentage' => 25,
            'recent_events' => [
                ['event_type' => 'sterile_breach', 'event_payload' => ['item' => 'table']]
            ]
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['success', 'data' => [
                'interaction_id', 'mode', 'short_text', 'display_text', 'speech_text', 'severity'
            ]]);

        $this->assertDatabaseHas('vr_ai_interactions', [
            'vr_session_id' => $session->id,
            'trigger_event_type' => 'sterile_breach',
            'hint_type' => 'hint'
        ]);
        $this->assertSame(0, \Illuminate\Support\Facades\DB::transactionLevel());
    }

    /** @test */
    public function headset_can_trigger_ai_reminder_generation()
    {
        // Positive learner-bearer WebXR oracle; a headset may host its browser.
        // This is NOT paired-native Quest/device-token authentication or device E2E.
        $this->user->update(['role' => User::ROLE_STUDENT, 'status' => User::STATUS_ACTIVE, 'can_bypass_prerequisites' => false]);
        $module = $this->module;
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

        $response = $this->withToken($bearer)->postJson('/api/v1/vr/ai/reminder', [
            'session_id' => $session->id,
            'topic' => 'hygiene',
            'module_slug' => 'gmp-sterile'
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.mode', 'reminder');
        $this->assertSame(0, \Illuminate\Support\Facades\DB::transactionLevel());
    }

    /** @test */
    public function headset_can_trigger_ai_feedback_generation()
    {
        // Positive learner-bearer WebXR oracle; a headset may host its browser.
        // This is NOT paired-native Quest/device-token authentication or device E2E.
        $this->user->update(['role' => User::ROLE_STUDENT, 'status' => User::STATUS_ACTIVE, 'can_bypass_prerequisites' => false]);
        $module = $this->module;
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

        $response = $this->withToken($bearer)->postJson('/api/v1/vr/ai/feedback', [
            'session_id' => $session->id,
            'event_type' => 'gowning_step',
            'event' => ['event_type' => 'gowning_step', 'is_correct' => false],
            'module_slug' => 'gmp-sterile'
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.mode', 'feedback')
            ->assertJsonPath('data.severity', 'warning');
        $this->assertSame(0, \Illuminate\Support\Facades\DB::transactionLevel());
    }

    /** @test */
    public function a_user_can_use_stateless_chat()
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/ai/chat', [
            'message' => 'Apa syarat masuk cleanroom?',
            'context' => ['module' => 'sterile_basics']
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.role', 'assistant');
        
        // Mock response should contain pharma keywords
        $this->assertStringContainsString('CPOB', $response->json('data.content'));
    }
}
