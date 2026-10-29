<?php

namespace Tests\Feature\Api\V1\Vr;

use App\Enums\AssessmentStatus;
use App\Enums\AssessmentType;
use App\Models\{Assessment, AssessmentAttempt, Scene, TrainingModule, User, VrDevice, VrSession};
use App\Services\VrSessionIntegrityService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Hash, Schema};
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VrEntrySnapshotTest extends TestCase
{
    use RefreshDatabase;
    private User $student;
    private Scene $scene;
    private TrainingModule $module;
    private VrDevice $device;
    private Assessment $pretest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->student = User::factory()->create(['role' => 'student']);
        $this->module = TrainingModule::factory()->create(['slug' => 'snapshot-scene', 'is_active' => true]);
        $this->scene = Scene::create(['training_module_id' => $this->module->id, 'slug' => 'snapshot-scene', 'title' => 'Synthetic scene']);
        foreach (['A', 'B'] as $slug) { $this->scene->steps()->create(['slug' => $slug, 'title' => $slug, 'is_required' => true]); }
        $this->device = VrDevice::factory()->create(['user_id' => $this->student->id, 'status' => 'active',
            'device_token_hash' => Hash::make('synthetic-entry-test-only'), 'last_seen_at' => now()]);
        $this->pretest = Assessment::create(['module_id' => $this->module->id, 'type' => AssessmentType::PRETEST->value,
            'title' => 'Synthetic pretest', 'status' => AssessmentStatus::ACTIVE->value,
            'number_of_questions_to_take' => 1, 'passing_score' => 80, 'time_limit_minutes' => 15]);
        $this->actingAs($this->student);
        $this->withHeaders(['X-VR-Headset-ID' => $this->device->headset_identifier]);
    }

    public static function transports(): array { return [['webxr'], ['mobile'], ['headset']]; }

    private function completedPretest(): AssessmentAttempt
    {
        return AssessmentAttempt::create(['assessment_id' => $this->pretest->id, 'user_id' => $this->student->id,
            'context_module_id' => $this->module->id, 'context_assessment_type' => AssessmentType::PRETEST->value,
            'status' => 'failed', 'score' => 0, 'passed' => false, 'completed_at' => now()]);
    }

    private function start(string $transport, array $extra = [])
    {
        return match ($transport) {
            'webxr' => $this->postJson('/api/v1/vr/webxr/sessions/start', $extra + ['scene_slug' => $this->scene->slug]),
            'mobile' => $this->postJson('/api/v1/vr/sessions/start', $extra + ['module_slug' => $this->module->slug]),
            'headset' => $this->postJson('/api/v1/vr/headset/sessions/start', $extra + ['training_module_id' => $this->module->id, 'scene_slug' => $this->scene->slug, 'device_access_token' => 'synthetic-entry-test-only']),
        };
    }

    private function evidence(VrSession $session, string $slug): void
    {
        app(VrSessionIntegrityService::class)->step($session, $this->student->id, $session->device_id, ['step_slug' => $slug, 'score' => 0, 'time_seconds' => 0]);
    }

    #[DataProvider('transports')]
    public function test_incomplete_pretest_denied_consistently(string $transport): void
    {
        $this->start($transport)->assertForbidden()->assertJsonPath('errors.code', 'vr_pretest_required');
        $this->assertDatabaseCount('vr_sessions', 0);
    }

    #[DataProvider('transports')]
    public function test_failed_completed_pretest_allows_idempotent_start_and_final_retake(string $transport): void
    {
        $attempt = $this->completedPretest(); $attemptBefore = $attempt->fresh()->getAttributes();
        $id = $this->start($transport)->assertSuccessful()->json('data.session_id');
        $session = VrSession::findOrFail($id);
        $this->evidence($session, 'A'); $before = $session->fresh()->getAttributes();
        $evidence = $session->stepCompletions()->first()->getAttributes();
        $this->travel(1)->minutes();
        $this->start($transport)->assertOk()->assertJsonPath('data.session_id', $id)->assertJsonPath('data.completed_steps', ['A']);
        $this->assertDatabaseCount('vr_sessions', 1);
        $this->assertSame($before, $session->fresh()->getAttributes());
        $this->assertSame($evidence, $session->stepCompletions()->first()->getAttributes());
        $this->assertSame($attemptBefore, $attempt->fresh()->getAttributes());
        $this->evidence($session, 'B');
        app(VrSessionIntegrityService::class)->finish($session, $this->student->id, $session->device_id, []);
        $next = $this->start($transport)->assertSuccessful()->json('data.session_id');
        $this->assertNotSame($id, $next); $this->assertDatabaseCount('vr_sessions', 2);
    }

    #[DataProvider('transports')]
    public function test_instructor_and_bypass_entry_remain_authorized(string $transport): void
    {
        $this->student->update(['role' => 'instructor']);
        $id = $this->start($transport)->assertSuccessful()->json('data.session_id');
        $this->assertSame('instructor', VrSession::find($id)->summary_json['access_mode']);
        $this->student->update(['role' => 'student', 'can_bypass_prerequisites' => true]);
        $this->start($transport)->assertOk()->assertJsonPath('data.session_id', $id);
    }

    public function test_snapshot_retains_required_B_when_live_B_becomes_optional(): void
    {
        $this->completedPretest(); $session = VrSession::find($this->start('webxr')->json('data.session_id'));
        $snapshot = $session->completion_rule_snapshot;
        $this->scene->steps()->where('slug', 'B')->update(['is_required' => false]);
        $this->start('webxr')->assertOk()->assertJsonPath('data.steps.1.is_required', true);
        $this->evidence($session, 'A');
        $this->postJson("/api/v1/vr/webxr/sessions/{$session->id}/finish", [])->assertUnprocessable()->assertJsonPath('errors.missing_required_steps', ['B']);
        $this->evidence($session, 'B');
        $this->postJson("/api/v1/vr/webxr/sessions/{$session->id}/finish", [])->assertOk()->assertJsonPath('data.required_count', 2);
        $this->assertSame($snapshot, $session->fresh()->completion_rule_snapshot);
    }

    public function test_new_required_B_applies_only_to_new_session(): void
    {
        $this->completedPretest(); $this->scene->steps()->where('slug', 'B')->update(['is_required' => false]);
        $session = VrSession::find($this->start('webxr')->json('data.session_id'));
        $this->scene->steps()->where('slug', 'B')->update(['is_required' => true]);
        $this->evidence($session, 'A');
        $this->postJson("/api/v1/vr/webxr/sessions/{$session->id}/finish", [])->assertOk()->assertJsonPath('data.required_count', 1);
        $new = VrSession::find($this->start('webxr')->json('data.session_id'));
        $this->assertSame(['A', 'B'], $new->completion_rule_snapshot['required_step_slugs']);
        $this->evidence($new, 'A');
        $this->postJson("/api/v1/vr/webxr/sessions/{$new->id}/finish", [])->assertUnprocessable()->assertJsonPath('errors.missing_required_steps', ['B']);
    }

    public function test_current_and_facts_exclude_null_duplicates_and_foreign_rows(): void
    {
        $this->completedPretest(); $session = VrSession::find($this->start('webxr')->json('data.session_id'));
        // Test-only schema relaxation simulates malformed/older nullable legacy rows.
        // The shipped schema is NOT changed; DB is guarded SQLite :memory:.
        Schema::table('vr_step_completions', fn (Blueprint $table) => $table->timestamp('completed_at')->nullable()->change());
        $this->evidence($session, 'A'); $session->stepCompletions()->first()->replicate()->save();
        $session->stepCompletions()->create(['scene_step_id' => $this->scene->steps()->where('slug', 'B')->value('id'), 'completed_at' => null]);
        $foreign = Scene::create(['training_module_id' => $this->module->id, 'slug' => 'foreign', 'title' => 'Foreign']);
        $foreignStep = $foreign->steps()->create(['slug' => 'foreign', 'title' => 'Foreign']);
        $session->stepCompletions()->create(['scene_step_id' => $foreignStep->id, 'completed_at' => now()]);
        $this->getJson('/api/v1/vr/webxr/sessions/current')->assertOk()->assertJsonPath('data.completed_steps', ['A']);
        $this->getJson('/api/v1/vr/sessions/current')->assertOk()->assertJsonPath('data.completed_steps', ['A']);
        $facts = app(VrSessionIntegrityService::class)->evidenceFacts($session, $this->scene);
        $this->assertSame(['A'], $facts['completed_steps']); $this->assertSame(['B'], $facts['missing_required_steps']);
        $this->assertDatabaseCount('vr_step_completions', 4);
    }

    public function test_legacy_missing_or_corrupt_snapshot_fails_closed_without_mutation(): void
    {
        $this->completedPretest(); $session = VrSession::find($this->start('webxr')->json('data.session_id'));
        $original = $session->completion_rule_snapshot;
        foreach ([null, array_merge($original, ['required_step_ids' => []])] as $rule) {
            $session->update(['completion_rule_snapshot' => $rule]); $before = $session->fresh()->getAttributes();
            $this->start('webxr')->assertStatus(409);
            $this->postJson("/api/v1/vr/webxr/sessions/{$session->id}/finish", [])->assertStatus(409);
            $this->assertSame($before, $session->fresh()->getAttributes()); $this->assertDatabaseCount('vr_sessions', 1);
        }
    }

    public function test_multiple_active_sessions_fail_closed(): void
    {
        $this->completedPretest(); $id = $this->start('webxr')->json('data.session_id');
        VrSession::find($id)->replicate()->save();
        $this->start('webxr')->assertStatus(409)->assertJsonPath('errors.code', 'vr_active_sessions_ambiguous');
        $this->getJson('/api/v1/vr/webxr/sessions/current')->assertStatus(409);
        $this->assertDatabaseCount('vr_sessions', 2);
    }

    public function test_explicit_scene_transition_preserves_evidence_and_is_atomic(): void
    {
        $this->student->update(['can_bypass_prerequisites' => true]);
        $old = VrSession::find($this->start('webxr')->json('data.session_id')); $this->evidence($old, 'A');
        $this->scene = Scene::create(['training_module_id' => $this->module->id, 'slug' => 'next-scene', 'title' => 'Next']);
        $this->start('webxr')->assertStatus(409);
        $this->start('webxr', ['replace_session_id' => $old->id])->assertUnprocessable();
        $this->assertSame('playing', $old->fresh()->session_status); $this->assertDatabaseCount('vr_sessions', 1);
        $this->scene->steps()->create(['slug' => 'next', 'title' => 'Next']);
        $this->start('webxr', ['replace_session_id' => $old->id])->assertCreated();
        $this->assertSame('interrupted', $old->fresh()->session_status); $this->assertDatabaseCount('vr_step_completions', 1);
    }

    public function test_json_object_key_order_does_not_invalidate_snapshot(): void
    {
        $this->completedPretest(); $session = VrSession::find($this->start('webxr')->json('data.session_id'));
        $session->update(['completion_rule_snapshot' => array_reverse($session->completion_rule_snapshot, true)]);
        $this->start('webxr')->assertOk()->assertJsonPath('data.session_id', $session->id);
    }

    public function test_explicit_legacy_interruption_allows_fresh_snapshot_without_backfill(): void
    {
        $this->completedPretest(); $id = $this->start('webxr')->json('data.session_id');
        $legacy = VrSession::find($id); $this->evidence($legacy, 'A');
        $legacy->update(['completion_rule_snapshot' => null, 'completion_rule_hash' => null, 'completion_rule_captured_at' => null]);
        $started = $legacy->started_at; $evidence = $legacy->stepCompletions()->first()->getAttributes();
        $this->getJson('/api/v1/vr/webxr/sessions/current')->assertJsonPath('data.resumable', false);
        $this->postJson("/api/v1/vr/webxr/sessions/{$id}/interrupt", ['reason' => 'Explicit legacy restart'])->assertOk();
        $freshId = $this->start('webxr')->assertCreated()->json('data.session_id');
        $this->assertNotSame($id, $freshId);
        $this->assertSame('interrupted', $legacy->fresh()->session_status);
        $this->assertNull($legacy->fresh()->completion_rule_snapshot);
        $this->assertNull($legacy->fresh()->completed_at);
        $this->assertEquals($started, $legacy->fresh()->started_at);
        $this->assertSame($evidence, $legacy->stepCompletions()->first()->getAttributes());
        $this->assertNotNull(VrSession::find($freshId)->completion_rule_snapshot);
    }

    public function test_headset_eligibility_uses_validated_device_owner_not_request_actor(): void
    {
        $this->completedPretest();
        $owner = User::factory()->create(['role' => 'student']);
        $this->device->update(['user_id' => $owner->id]);
        $this->start('headset')->assertForbidden()->assertJsonPath('errors.code', 'vr_pretest_required');
        $this->assertDatabaseCount('vr_sessions', 0);
    }

    public function test_active_status_with_final_facts_is_never_resumable(): void
    {
        $this->completedPretest(); $session = VrSession::find($this->start('webxr')->json('data.session_id'));
        $session->update(['completed_at' => now()]);
        $before = $session->fresh()->getAttributes();
        $this->getJson('/api/v1/vr/sessions/current')->assertStatus(409);
        $this->getJson('/api/v1/vr/webxr/sessions/current')->assertStatus(409);
        $this->start('webxr')->assertStatus(409);
        $this->assertSame($before, $session->fresh()->getAttributes());
    }
}
