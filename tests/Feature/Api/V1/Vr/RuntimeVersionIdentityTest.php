<?php

namespace Tests\Feature\Api\V1\Vr;

use App\Models\{RuntimeVersion, Scene, TrainingModule, User, VrSession};
use App\Services\RuntimeVersionService;
use App\Services\VrSessionIntegrityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class RuntimeVersionIdentityTest extends TestCase
{
    use RefreshDatabase;

    private function identity(string $scene = 'hygiene'): array
    {
        return [
            'package_key' => 'pharmvr-webxr', 'package_version' => 'synthetic-test-1',
            'scene_slug' => $scene, 'scene_version' => 'synthetic-scene-1',
            'content_version_ref' => null, 'evidence_version_ref' => null,
        ];
    }

    private function makeVrSession(string $slug = 'hygiene'): VrSession
    {
        $user = User::factory()->create();
        $module = TrainingModule::factory()->create();
        $scene = Scene::create(['training_module_id' => $module->id, 'slug' => $slug, 'title' => 'Synthetic scene']);
        return VrSession::create(['user_id' => $user->id, 'training_module_id' => $module->id,
            'scene_id' => $scene->id, 'session_status' => 'playing', 'started_at' => now()]
            + app(VrSessionIntegrityService::class)->captureRule($scene));
    }

    public function test_published_identity_is_deterministic_idempotent_and_immutable(): void
    {
        $service = app(RuntimeVersionService::class);
        $first = $service->publish($this->identity());
        $this->assertSame($service->hash($this->identity()), $first->identity_hash);
        $this->assertSame($first->id, $service->publish(array_reverse($this->identity(), true))->id);
        $this->assertDatabaseCount('runtime_versions', 1);
        $this->expectException(LogicException::class);
        $first->update(['scene_version' => 'tampered']);
    }

    public function test_published_identity_cannot_be_deleted(): void
    {
        $version = app(RuntimeVersionService::class)->publish($this->identity());
        $this->expectException(LogicException::class);
        $version->delete();
    }

    public function test_session_capture_is_optional_one_time_and_preserves_legacy_facts(): void
    {
        $service = app(RuntimeVersionService::class);
        $legacy = $this->makeVrSession();
        $before = $legacy->fresh()->getAttributes();
        $version = $service->publish($this->identity());
        $this->assertNull($legacy->fresh()->runtime_version_id);
        $this->assertSame($legacy->id, $service->bindSession($legacy, $version)->id);
        $this->assertSame($version->id, $service->bindSession($legacy, $version)->runtime_version_id);
        $after = $legacy->fresh()->getAttributes();
        unset($before['runtime_version_id'], $after['runtime_version_id'], $before['updated_at'], $after['updated_at']);
        $this->assertSame($before, $after);
        $other = $service->publish(array_replace($this->identity(), ['scene_version' => 'synthetic-scene-2']));
        $this->expectException(LogicException::class);
        $service->bindSession($legacy, $other);
    }

    public function test_mismatched_scene_or_final_session_cannot_capture_version(): void
    {
        $service = app(RuntimeVersionService::class);
        $session = $this->makeVrSession();
        $wrong = $service->publish($this->identity('other-scene'));
        try {
            $service->bindSession($session, $wrong);
            $this->fail('Mismatched scene was accepted.');
        } catch (LogicException) {
            $this->assertNull($session->fresh()->runtime_version_id);
        }
        $session->update(['session_status' => 'completed', 'completed_at' => now()]);
        $this->expectException(LogicException::class);
        $service->bindSession($session, $service->publish($this->identity()));
    }

    public function test_legacy_session_without_frozen_rule_cannot_gain_a_version_link(): void
    {
        $service = app(RuntimeVersionService::class);
        $session = $this->makeVrSession();
        $session->update(['completion_rule_snapshot' => null, 'completion_rule_hash' => null,
            'completion_rule_captured_at' => null]);
        $this->expectException(LogicException::class);
        $service->bindSession($session, $service->publish($this->identity()));
    }

    public function test_captured_session_link_rejects_direct_eloquent_reassignment(): void
    {
        $service = app(RuntimeVersionService::class);
        $session = $this->makeVrSession();
        $original = $service->publish($this->identity());
        $other = $service->publish(array_replace($this->identity(), ['scene_version' => 'synthetic-scene-2']));
        $service->bindSession($session, $original);
        try {
            $session->fresh()->update(['runtime_version_id' => $other->id]);
            $this->fail('Captured session link changed.');
        } catch (LogicException) {
            $this->assertSame($original->id, $session->fresh()->runtime_version_id);
        }
    }

    public function test_additive_schema_and_destructive_rollback_guard(): void
    {
        $this->assertTrue(Schema::hasColumns('runtime_versions', [
            'package_key', 'scene_slug', 'identity_hash', 'published_at',
        ]));
        $this->assertTrue(Schema::hasColumn('vr_sessions', 'runtime_version_id'));
        $migration = require database_path('migrations/2026_09_25_000001_add_runtime_version_identity.php');
        $this->expectException(LogicException::class);
        $migration->down();
    }
}
