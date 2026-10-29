<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AdminExceptionRenderingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
    }

    public function test_guest_html_redirects_to_login_but_json_is_unauthorized(): void
    {
        $this->get('/admin/vr-scene-layouts')->assertRedirect('/admin/login');
        $this->getJson('/admin/vr-scene-layouts')->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_student_cannot_access_admin_after_exception_rendering_fix(): void
    {
        $student = User::factory()->create(['role' => User::ROLE_STUDENT]);
        $this->actingAs($student)->get('/admin/vr-scene-layouts')->assertRedirect('/')
            ->assertSessionHas('error');
        $this->actingAs($student)->getJson('/admin/vr-scene-layouts')->assertForbidden();
    }

    public function test_validation_json_preserves_errors_and_status_when_debug_is_off(): void
    {
        Route::middleware('web')->post('/admin/test-validation-rendering', function () {
            throw ValidationException::withMessages(['layout_json' => 'Synthetic invalid layout.']);
        });
        $this->postJson('/admin/test-validation-rendering')
            ->assertUnprocessable()->assertJsonValidationErrors('layout_json');
    }

    public static function httpStatuses(): array
    {
        return [[403], [404], [419], [429]];
    }

    #[DataProvider('httpStatuses')]
    public function test_http_exceptions_keep_their_status(int $status): void
    {
        Route::middleware('web')->get('/admin/test-http-rendering', fn () => abort($status));
        $this->get('/admin/test-http-rendering')->assertStatus($status);
    }

    public function test_unexpected_html_exception_is_still_a_sanitized_500(): void
    {
        Route::middleware('web')->get('/admin/test-unexpected-rendering', function () {
            throw new RuntimeException('synthetic-internal-detail-must-not-leak');
        });
        $this->get('/admin/test-unexpected-rendering')->assertStatus(500)
            ->assertSee('System Exception')
            ->assertDontSee('synthetic-internal-detail-must-not-leak');
    }
}
