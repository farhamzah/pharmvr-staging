<?php

namespace Tests\Feature\Security;

use App\Models\AiAvatarProfile;
use App\Models\AiAvatarScenePrompt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhvrR07AdminAiUpdateValidationTest extends TestCase
{
    use RefreshDatabase;

    private function fixtures(): array
    {
        $profile = AiAvatarProfile::create(['name' => 'Synthetic guide', 'slug' => 'r07-guide', 'is_active' => true]);
        $prompt = AiAvatarScenePrompt::create(['avatar_profile_id' => $profile->id, 'scene_key' => 'synthetic_scene', 'prompt_text' => 'Synthetic guidance', 'is_active' => true]);
        return [$profile, $prompt];
    }

    private function admin(string $role = 'admin', string $status = User::STATUS_ACTIVE): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => $role, 'status' => $status]));
    }

    public function test_active_admin_updates_allowlisted_fields_json_and_activation(): void
    {
        [$profile, $prompt] = $this->fixtures();
        $this->admin();
        $this->patchJson('/api/v1/admin/ai/avatars/'.$profile->id, [
            'name' => 'Updated synthetic guide', 'slug' => $profile->slug,
            'allowed_topics' => ['synthetic topic'], 'allowed_topics_json' => ['injected'],
            'is_active' => false, 'id' => 9001, 'created_at' => '2000-01-01',
        ])->assertOk();
        $profile->refresh();
        $this->assertSame('Updated synthetic guide', $profile->name);
        $this->assertSame(['synthetic topic'], $profile->allowed_topics_json);
        $this->assertFalse((bool) $profile->is_active);
        $this->assertNotSame(9001, $profile->id);
        $this->assertNotSame('2000-01-01', $profile->created_at->format('Y-m-d'));
        $this->patchJson('/api/v1/admin/ai/scene-prompts/'.$prompt->id, [
            'suggested_questions' => ['Synthetic question?'], 'suggested_questions_json' => ['injected'], 'is_active' => false,
        ])->assertOk();
        $this->assertSame(['Synthetic question?'], $prompt->fresh()->suggested_questions_json);
        $this->assertFalse((bool) $prompt->fresh()->is_active);
        $this->patchJson('/api/v1/admin/ai/avatars/'.$profile->id, ['is_active' => true])->assertOk();
        $this->assertTrue((bool) $profile->fresh()->is_active);
    }

    public function test_superadmin_can_activate_but_unvalidated_column_names_cannot_mutate(): void
    {
        [$profile, $prompt] = $this->fixtures();
        $this->admin(User::ROLE_SUPER_ADMIN);
        foreach (['avatars' => $profile, 'scene-prompts' => $prompt] as $route => $model) {
            $before = $model->fresh()->getAttributes();
            $this->patchJson('/api/v1/admin/ai/'.$route.'/'.$model->id, [
                'id' => 9001, 'allowed_topics_json' => ['injected'], 'suggested_questions_json' => ['injected'],
            ])->assertOk();
            $after = $model->fresh()->getAttributes();
            unset($before['updated_at'], $after['updated_at']);
            $this->assertSame($before, $after);
        }
    }

    public function test_invalid_types_relations_and_duplicate_slug_do_not_mutate_records(): void
    {
        [$profile, $prompt] = $this->fixtures();
        AiAvatarProfile::create(['name' => 'Other', 'slug' => 'r07-taken']);
        $this->admin();
        $cases = [
            ['avatars', $profile, ['slug' => 'r07-taken']],
            ['avatars', $profile, ['name' => '']],
            ['avatars', $profile, ['default_module_id' => 999999]],
            ['avatars', $profile, ['allowed_topics' => 'invalid']],
            ['avatars', $profile, ['is_active' => 'truthy']],
            ['scene-prompts', $prompt, ['avatar_profile_id' => 999999]],
            ['scene-prompts', $prompt, ['prompt_text' => '']],
            ['scene-prompts', $prompt, ['scene_key' => str_repeat('x', 101)]],
            ['scene-prompts', $prompt, ['suggested_questions' => 'invalid']],
            ['scene-prompts', $prompt, ['is_active' => ['invalid']]],
        ];
        foreach ($cases as [$route, $model, $data]) {
            $before = $model->fresh()->getAttributes();
            $this->patchJson('/api/v1/admin/ai/'.$route.'/'.$model->id, $data)->assertUnprocessable();
            $this->assertSame($before, $model->fresh()->getAttributes());
        }
    }

    public function test_anonymous_cannot_update_either_record(): void
    {
        [$profile, $prompt] = $this->fixtures();
        foreach (['avatars' => $profile, 'scene-prompts' => $prompt] as $route => $model) {
            $before = $model->fresh()->getAttributes();
            $this->patchJson('/api/v1/admin/ai/'.$route.'/'.$model->id, ['is_active' => false])->assertUnauthorized();
            $this->assertSame($before, $model->fresh()->getAttributes());
        }
    }

    public function test_nonadmin_and_inactive_admin_cannot_mutate_records(): void
    {
        [$profile, $prompt] = $this->fixtures();
        foreach ([['student', User::STATUS_ACTIVE], ['instructor', User::STATUS_ACTIVE], ['admin', User::STATUS_INACTIVE], [User::ROLE_SUPER_ADMIN, User::STATUS_INACTIVE]] as [$role, $status]) {
            $this->admin($role, $status);
            foreach (['avatars' => $profile, 'scene-prompts' => $prompt] as $route => $model) {
                $before = $model->fresh()->getAttributes();
                $this->patchJson('/api/v1/admin/ai/'.$route.'/'.$model->id, ['is_active' => false])->assertForbidden();
                $this->assertSame($before, $model->fresh()->getAttributes());
            }
        }
    }

    public function test_missing_route_record_cannot_update_a_body_supplied_identifier(): void
    {
        [$profile, $prompt] = $this->fixtures();
        $this->admin();
        foreach (['avatars' => $profile, 'scene-prompts' => $prompt] as $route => $model) {
            $before = $model->fresh()->getAttributes();
            $this->patchJson('/api/v1/admin/ai/'.$route.'/999999', ['id' => $model->id, 'is_active' => false])->assertNotFound();
            $this->assertSame($before, $model->fresh()->getAttributes());
        }
    }
}
