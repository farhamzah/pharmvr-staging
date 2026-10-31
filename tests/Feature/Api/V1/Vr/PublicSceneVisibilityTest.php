<?php

namespace Tests\Feature\Api\V1\Vr;

use App\Models\Scene;
use App\Models\SceneStep;
use App\Models\TrainingModule;
use Database\Seeders\SceneSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSceneVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_scene_endpoints_hide_inactive_scenes_even_with_direct_urls(): void
    {
        $module = TrainingModule::factory()->create(['slug' => 'public-scene-visibility-test']);

        $active = Scene::create([
            'training_module_id' => $module->id,
            'slug' => 'hygiene',
            'title' => 'Hygiene',
            'is_active' => true,
            'order_index' => 3,
        ]);
        $active->steps()->create([
            'slug' => 'wash',
            'title' => 'Handwashing',
            'order_index' => 1,
            'is_required' => true,
        ]);

        $inactive = Scene::create([
            'training_module_id' => $module->id,
            'slug' => 'ppic',
            'title' => 'Unpublished PPIC',
            'is_active' => false,
            'priority' => 'P2',
            'order_index' => 23,
        ]);
        // A hidden scene must remain hidden even when it has steps.
        $inactive->steps()->create([
            'slug' => 'draft-step',
            'title' => 'Draft step',
            'order_index' => 1,
            'is_required' => true,
        ]);

        $this->getJson('/api/v1/vr/scenes')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'hygiene'])
            ->assertJsonMissing(['slug' => 'ppic']);

        $this->getJson('/api/v1/vr/scenes/hygiene')
            ->assertOk()
            ->assertJsonPath('data.slug', 'hygiene');

        $this->getJson('/api/v1/vr/scenes/hygiene/steps')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'wash');

        $this->getJson('/api/v1/vr/scenes/ppic')->assertNotFound();
        $this->getJson('/api/v1/vr/scenes/ppic/steps')->assertNotFound();
    }

    public function test_reseeding_does_not_republish_unfinished_p2_rooms(): void
    {
        $this->seed(SceneSeeder::class);

        $this->assertSame(21, Scene::count());
        $this->assertSame(82, SceneStep::count());
        $this->assertSame(18, Scene::active()->count());

        foreach (['ppic', 'purchasing', 'engineering'] as $slug) {
            $this->assertDatabaseHas('scenes', [
                'slug' => $slug,
                'is_active' => false,
            ]);
        }

        $this->seed(SceneSeeder::class);

        $this->assertSame(21, Scene::count());
        $this->assertSame(82, SceneStep::count());
        $this->assertSame(18, Scene::active()->count());

        foreach (['ppic', 'purchasing', 'engineering'] as $slug) {
            $this->assertDatabaseHas('scenes', [
                'slug' => $slug,
                'is_active' => false,
            ]);
        }
    }
}
