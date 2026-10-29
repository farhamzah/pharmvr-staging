<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\AuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PhvrR07AuthIdentityAndResetPrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // A non-network terminal handler is required even when Http::fake short-circuits requests.
        Http::swap(new class extends \Illuminate\Http\Client\Factory {
            public function createPendingRequest()
            {
                return parent::createPendingRequest()->setHandler(new \GuzzleHttp\Handler\MockHandler());
            }
        });
        Http::preventStrayRequests();
    }

    private function payload(): array
    {
        return ['aud' => 'synthetic-r07-client', 'iss' => 'https://accounts.google.com', 'email_verified' => 'true',
            'sub' => 'synthetic-r07-subject', 'email' => 'oauth@example.test', 'name' => 'Synthetic User'];
    }

    public function test_password_reset_external_response_is_identical_for_existing_missing_and_throttled_accounts(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'registered@example.test', 'status' => User::STATUS_ACTIVE]);
        $responses = [];
        foreach (['registered@example.test', 'missing@example.test', 'registered@example.test'] as $email) {
            $response = $this->postJson('/api/v1/auth/forgot-password', ['email' => $email]);
            $response->assertOk();
            $responses[] = $response->json();
        }
        $this->assertSame($responses[0], $responses[1]);
        $this->assertSame($responses[0], $responses[2]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_reset_delivery_error_has_the_same_neutral_service_response(): void
    {
        Password::shouldReceive('sendResetLink')->once()->andThrow(new \RuntimeException('Synthetic delivery failure'));
        $this->assertSame(__(Password::RESET_LINK_SENT), app(AuthService::class)->forgotPassword(['email' => 'synthetic@example.test']));
    }

    public function test_invalid_google_identity_is_rejected_before_user_or_token_creation(): void
    {
        config(['services.google.client_id' => 'synthetic-r07-client']);
        $base = $this->payload();
        $cases = [
            array_replace($base, ['aud' => 'wrong-client']), array_replace($base, ['aud' => ['synthetic-r07-client']]),
            array_replace($base, ['iss' => 'https://issuer.example.invalid']), array_replace($base, ['email_verified' => false]),
            array_replace($base, ['email_verified' => 'false']), array_replace($base, ['email_verified' => 1]),
            array_diff_key($base, ['aud' => true]), array_diff_key($base, ['iss' => true]),
            array_diff_key($base, ['email_verified' => true]), array_replace($base, ['sub' => '']),
            array_replace($base, ['email' => 'invalid']),
        ];
        foreach ($cases as $payload) {
            Http::fake(['*' => Http::response($payload)]);
            try {
                app(AuthService::class)->googleLogin('synthetic-token');
                $this->fail('Invalid identity was accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('google_token', $e->errors());
            }
            $this->assertDatabaseCount('users', 0);
            $this->assertDatabaseCount('personal_access_tokens', 0);
        }
    }

    public function test_absent_client_configuration_fails_closed_without_provider_request(): void
    {
        Http::fake();
        config(['services.google.client_id' => '']);
        try {
            app(AuthService::class)->googleLogin('synthetic-token');
            $this->fail('Missing client identity was accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('google_token', $e->errors());
        }
        Http::assertNothingSent();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_verified_google_identity_preserves_active_login_and_rejects_inactive_user(): void
    {
        config(['services.google.client_id' => 'synthetic-r07-client']);
        $user = User::factory()->create(['email' => 'oauth@example.test', 'status' => User::STATUS_ACTIVE]);
        Http::fake(['*' => Http::response($this->payload())]);
        $result = app(AuthService::class)->googleLogin('synthetic-token');
        $this->assertSame($user->id, $result['user']->id);
        $this->assertNotEmpty($result['token']);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $user->update(['status' => User::STATUS_INACTIVE]);
        try {
            app(AuthService::class)->googleLogin('synthetic-token');
            $this->fail('Inactive user was accepted');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_verified_new_google_identity_supports_the_other_documented_issuer_form(): void
    {
        config(['services.google.client_id' => 'synthetic-r07-client']);
        Http::fake(['*' => Http::response(array_replace($this->payload(), ['iss' => 'accounts.google.com', 'email_verified' => true]))]);
        $result = app(AuthService::class)->googleLogin('synthetic-token');
        $this->assertNotEmpty($result['token']);
        $this->assertSame(User::STATUS_ACTIVE, $result['user']->status);
        // Preserve the pre-existing Google new-user role; this lease does not migrate roles.
        $this->assertSame('user', $result['user']->role);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_invalid_identity_cannot_modify_an_existing_account_or_issue_token(): void
    {
        config(['services.google.client_id' => 'synthetic-r07-client']);
        $user = User::factory()->create(['email' => 'oauth@example.test', 'status' => User::STATUS_ACTIVE]);
        $before = $user->fresh()->getAttributes();
        Http::fake(['*' => Http::response(array_replace($this->payload(), ['aud' => 'wrong-client']))]);
        try {
            app(AuthService::class)->googleLogin('synthetic-token');
            $this->fail('Wrong audience accepted for existing account');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('google_token', $e->errors());
        }
        $this->assertSame($before, $user->fresh()->getAttributes());
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
