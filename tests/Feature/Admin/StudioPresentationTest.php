<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\VrSession;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\TrainingModule;
use App\Models\UserTrainingProgress;
use App\Providers\AppServiceProvider;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudioPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_uses_empty_backend_state_without_placeholder_claims(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => User::STATUS_ACTIVE]);

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee('PharmVR Studio')
            ->assertSee('No VR sessions recorded.')
            ->assertSee('No assessment attempts recorded.')
            ->assertDontSee('99.9%')
            ->assertDontSee('Growth Verified');
    }

    public function test_session_view_keeps_completion_verification_separate_from_session_status(): void
    {
        $this->seed(RbacSeeder::class);
        (new AppServiceProvider(app()))->boot();
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => User::STATUS_ACTIVE]);
        $admin->assignRole(User::ROLE_SUPER_ADMIN);
        $session = VrSession::factory()->completed()->create(['completion_verified_at' => null]);

        $this->actingAs($admin)->get('/admin/monitoring/vr?status=completed&sort=newest')
            ->assertOk()
            ->assertSee('#'.$session->id)
            ->assertSee('No verified completion');

        $this->actingAs($admin)->get('/admin/monitoring/vr/'.$session->id)
            ->assertOk()
            ->assertSee('No verified completion recorded')
            ->assertSee('They do not establish mastery');
    }

    public function test_student_detail_has_no_fabricated_rank_or_feedback(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => User::STATUS_ACTIVE]);
        $student = User::factory()->create(['role' => User::ROLE_STUDENT, 'status' => User::STATUS_ACTIVE]);

        $this->actingAs($admin)->get('/admin/reporting/users/'.$student->id)
            ->assertOk()
            ->assertSee('No learning progress recorded.')
            ->assertSee('No assessment attempts recorded.')
            ->assertSee('No VR sessions recorded.')
            ->assertDontSee('Top 5%')
            ->assertDontSee('Meta Quest 3');
    }

    public function test_progress_and_attempt_views_display_distinct_stored_states(): void
    {
        $this->seed(RbacSeeder::class);
        (new AppServiceProvider(app()))->boot();
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => User::STATUS_ACTIVE]);
        $admin->assignRole(User::ROLE_SUPER_ADMIN);
        $student = User::factory()->create(['role' => User::ROLE_STUDENT, 'status' => User::STATUS_ACTIVE]);
        $student->assignRole(User::ROLE_STUDENT);
        $module = TrainingModule::factory()->create();
        UserTrainingProgress::create([
            'user_id' => $student->id,
            'training_module_id' => $module->id,
            'status' => 'in_progress',
            'completion_percentage' => 60,
            'pre_test_status' => 'failed',
            'vr_status' => 'completed',
            'post_test_status' => 'failed',
        ]);
        $assessment = Assessment::factory()->create(['module_id' => $module->id]);
        AssessmentAttempt::create([
            'user_id' => $student->id,
            'assessment_id' => $assessment->id,
            'status' => 'completed',
            'score' => 95,
            'passed' => false,
            'completed_at' => now(),
        ]);

        $this->actingAs($admin)->get('/admin/monitoring/progress')
            ->assertOk()
            ->assertSee('Pretest:')
            ->assertSee('Failed')
            ->assertSee('VR:')
            ->assertSee('Completed')
            ->assertSee('Posttest:')
            ->assertSee('Failed');

        $this->actingAs($admin)->get('/admin/reporting/users/'.$student->id)
            ->assertOk()
            ->assertSee('95')
            ->assertSee('Not passed')
            ->assertDontSee('Top 5%');

        $this->actingAs($admin)->get('/admin/reporting/training?search='.urlencode($student->email))
            ->assertOk()->assertSee('60%');
        $this->actingAs($admin)->get('/admin/reporting/training?search='.urlencode($admin->email))
            ->assertOk()->assertSee('No student data matching criteria.');
    }

    public function test_unimplemented_report_export_does_not_claim_a_file_was_created(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'status' => User::STATUS_ACTIVE]);

        $this->actingAs($admin)->get('/admin/advanced-reports/export-csv?type=trends')
            ->assertStatus(501)
            ->assertDontSee('example.csv');
    }
}
