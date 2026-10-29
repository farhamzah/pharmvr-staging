<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (!app()->environment('local', 'testing')) {
            throw new \RuntimeException('Demo/content seeding is restricted to local or testing environments.');
        }

        $this->call([
            RbacSeeder::class,
            ContentSeeder::class,
            EducationModuleSeeder::class,
            SceneSeeder::class,
            VrSceneContentSeeder::class,
            VrSceneLayoutSeeder::class,
            AssessmentSeeder::class,
            HygieneAssessmentSeeder::class,
            GmpStandardRoomAssessmentSeeder::class,
            ProductionPathAssessmentSeeder::class,
        ]);
    }
}
