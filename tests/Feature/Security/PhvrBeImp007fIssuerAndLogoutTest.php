<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Models\WebxrHandoffToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhvrBeImp007fIssuerAndLogoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'phvr-r07-009-synthetic-client-id']);
    }

    use RefreshDatabase;

    private const PASSWORD = 'Synthetic-007F-only!';
    private const TICKET = 'synthetic-007f-handoff-ticket';

    private function account(string $status = User::STATUS_ACTIVE, string $email = 'issuer-007f@example.invalid'): User
    {
        return User::create(['name' => 'Synthetic 007F', 'email' => $email, 'password' => self::PASSWORD,
            'status' => $status, 'role' => User::ROLE_STUDENT]);
    }

    private function request(string $method, string $path, array $body = [], ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        return $this->json($method, '/api/v1/'.$path, $body, $token === null ? [] : ['Authorization' => 'Bearer '.$token]);
    }

    private function login(string $device): string
    {
        return $this->request('POST', 'auth/login', ['email' => 'issuer-007f@example.invalid',
            'password' => self::PASSWORD, 'device_name' => $device])->assertOk()->json('data.token');
    }

    private function snapshot(bool $includeTokens = true): array
    {
        $hashes = [];
        foreach (DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name") as $table) {
            if ($includeTokens || $table->name !== 'personal_access_tokens') {
                $hashes[$table->name] = hash('sha256', json_encode(DB::table($table->name)->get()));
            }
        }
        return $hashes; // In memory only; no row values or hashes exported.
    }

    private function fakeGoogle(string $email = 'issuer-007f@example.invalid', int $status = 200): void
    {
        // Guzzle chooses a transport even for Http::fake. Supply a throwing transport
        // instead of enabling cURL or URL streams in the offline runner.
        $factory = new class extends \Illuminate\Http\Client\Factory {
            protected function newPendingRequest()
            {
                return parent::newPendingRequest()->setHandler(static function () {
                    throw new \RuntimeException('Offline transport denied an unfaked request.');
                });
            }
        };
        $factory->preventStrayRequests();
        Http::swap($factory);
        // Synthetic exercise of EXISTING tokeninfo path, not audience/issuer/OAuth certification.
        Http::fake(['https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'aud' => config('services.google.client_id'),
                'iss' => 'https://accounts.google.com',
                'email_verified' => 'true',
            'email' => $email, 'name' => 'Synthetic provider identity',
            'sub' => 'synthetic-google-subject-007f', 'picture' => 'https://avatar.example.invalid/synthetic.png',
        ], $status)]);
    }

    public function test_synthetic_google_transport_still_rejects_unfaked_http(): void
    {
        $this->fakeGoogle();
        $this->expectException(\Illuminate\Http\Client\StrayRequestException::class);
        Http::get('https://unfaked.example.invalid/blocked');
    }

    private function ticket(int $userId, array $extra = []): WebxrHandoffToken
    {
        return WebxrHandoffToken::create($extra + ['user_id' => $userId,
            'token_hash' => WebxrHandoffToken::hashPlainToken(self::TICKET), 'expires_at' => now()->addMinute()]);
    }

    private function googleError(): array
    {
        return ['success' => false, 'message' => 'Invalid Google token.', 'errors' => ['google_token' => ['Invalid Google token.']]];
    }

    private function handoffError(): array
    {
        return ['success' => false, 'message' => 'Invalid WebXR handoff token.', 'data' => null, 'meta' => null, 'errors' => null];
    }

    private function noLogCalls(): void
    {
        foreach (['emergency','alert','critical','error','warning','notice','info','debug','log'] as $level) {
            Log::shouldNotHaveReceived($level);
        }
    }

    private function receipt(string $name, TestResponse $response): void
    {
        $directory = getenv('PHVR_006F_RECEIPTS');
        if (!$directory) return;
        $body = $response->json();
        if (isset($body['data']['token'])) $body['data']['token'] = '<SYNTHETIC_BEARER_REDACTED>';
        file_put_contents($directory.'/007f-response-'.$name.'.json', json_encode([
            'synthetic_only' => true, 'status' => $response->status(), 'body' => $body,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
    }

    public static function inactiveStatuses(): array
    {
        return ['pending' => [User::STATUS_PENDING], 'suspended' => [User::STATUS_SUSPENDED],
            'inactive' => [User::STATUS_INACTIVE], 'unknown' => ['unknown'], 'case mismatch' => ['ACTIVE']];
    }

    #[DataProvider('inactiveStatuses')]
    public function test_google_inactive_email_match_has_no_user_update_or_bearer(string $status): void
    {
        $user = $this->account($status);
        $user->update(['google_id' => 'synthetic-old-subject', 'avatar_url' => 'https://avatar.example.invalid/original.png']);
        $before = $this->snapshot();
        Log::spy();
        $this->fakeGoogle();
        $response = $this->request('POST', 'auth/google', ['id_token' => 'synthetic-google-token'])
            ->assertUnprocessable()->assertExactJson($this->googleError());
        $this->assertSame($before, $this->snapshot());
        $this->assertDatabaseCount('personal_access_tokens', 0);
        Http::assertSentCount(1);
        $this->noLogCalls();
        $this->receipt('google-denied', $response);
    }

    public function test_google_inactive_subject_match_does_not_update_or_issue(): void
    {
        $user = $this->account(User::STATUS_SUSPENDED);
        $user->update(['google_id' => 'synthetic-google-subject-007f']);
        $before = $this->snapshot();
        $this->fakeGoogle('changed-007f@example.invalid');
        $this->request('POST', 'auth/google', ['id_token' => 'synthetic-google-token'])
            ->assertUnprocessable()->assertExactJson($this->googleError());
        $this->assertSame($before, $this->snapshot());
        Http::assertSentCount(1);
    }

    public function test_google_active_existing_and_new_identity_follow_existing_synthetic_path(): void
    {
        $user = $this->account();
        $this->fakeGoogle();
        $response = $this->request('POST', 'auth/google', ['id_token' => 'synthetic-google-token'])
            ->assertOk()->assertJsonPath('message', 'Google login successful')->assertJsonPath('data.user.id', $user->id);
        $this->assertSame('synthetic-google-subject-007f', $user->fresh()->google_id);
        $this->assertSame(User::STATUS_ACTIVE, $user->fresh()->status);
        $this->assertSame(['*'], PersonalAccessToken::findToken($response->json('data.token'))->abilities);
        $this->request('GET', 'auth/me', token: $response->json('data.token'))->assertOk();
        Http::assertSentCount(1);
        $this->receipt('google-active', $response);
    }

    public function test_google_new_user_keeps_existing_active_default_without_oauth_certification(): void
    {
        $this->fakeGoogle();
        $response = $this->request('POST', 'auth/google', ['id_token' => 'synthetic-google-token'])->assertOk();
        $this->assertDatabaseCount('users', 1);
        $this->assertSame(User::STATUS_ACTIVE, User::first()->status);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        Http::assertSentCount(1);
        $this->request('GET', 'auth/me', token: $response->json('data.token'))->assertOk();
    }

    public function test_google_provider_rejection_keeps_existing_generic_error_and_zero_mutation(): void
    {
        $this->account();
        $before = $this->snapshot();
        $this->fakeGoogle(status: 400);
        $this->request('POST', 'auth/google', ['id_token' => 'synthetic-invalid-google-token'])
            ->assertUnprocessable()->assertExactJson($this->googleError());
        $this->assertSame($before, $this->snapshot());
        Http::assertSentCount(1);
    }

    #[DataProvider('inactiveStatuses')]
    public function test_handoff_inactive_account_does_not_consume_ticket_or_mint_bearer(string $status): void
    {
        $user = $this->account();
        $ticket = $this->ticket($user->id);
        $user->update(['status' => $status]); // Status changed between ticket issuance and exchange.
        $before = $this->snapshot();
        Log::spy();
        $response = $this->request('POST', 'auth/webxr/exchange', ['handoff_token' => self::TICKET])
            ->assertUnprocessable()->assertExactJson($this->handoffError());
        $this->assertNull($ticket->fresh()->used_at);
        $this->assertSame($before, $this->snapshot());
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->noLogCalls();
        $this->receipt('handoff-inactive', $response);
    }

    public function test_handoff_unresolvable_user_fault_fixture_is_rejected_before_consumption(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertGreaterThan(0, DB::transactionLevel());
        // Fault fixture only: defer FK validation in this rollback-only SQLite transaction.
        // A normal user deletion cascades and removes tickets; no production schema is changed.
        DB::statement('PRAGMA defer_foreign_keys = ON');
        $ticket = $this->ticket(999999);
        $before = $this->snapshot();
        $this->request('POST', 'auth/webxr/exchange', ['handoff_token' => self::TICKET])
            ->assertUnprocessable()->assertExactJson($this->handoffError());
        $this->assertNull($ticket->fresh()->used_at);
        $this->assertSame($before, $this->snapshot());
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_handoff_deleted_user_cascades_ticket_and_unknown_ticket_is_generic(): void
    {
        $user = $this->account();
        $this->ticket($user->id);
        $user->delete();
        $this->assertDatabaseCount('webxr_handoff_tokens', 0);
        $before = $this->snapshot();
        $this->request('POST', 'auth/webxr/exchange', ['handoff_token' => self::TICKET])
            ->assertUnprocessable()->assertExactJson($this->handoffError());
        $this->assertSame($before, $this->snapshot());
    }

    public function test_handoff_active_exchange_and_sequential_reuse_preserve_existing_contract(): void
    {
        $user = $this->account();
        $ticket = $this->ticket($user->id);
        $response = $this->request('POST', 'auth/webxr/exchange', ['handoff_token' => self::TICKET])
            ->assertOk()->assertJsonPath('data.token_type', 'Bearer')->assertJsonPath('data.user.id', $user->id);
        $this->assertNotNull($ticket->fresh()->used_at);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->request('GET', 'auth/me', token: $response->json('data.token'))->assertOk();
        $before = $this->snapshot();
        $this->request('POST', 'auth/webxr/exchange', ['handoff_token' => self::TICKET])->assertUnprocessable()
            ->assertJsonPath('message', 'WebXR handoff token has already been used.');
        $this->assertSame($before, $this->snapshot());
        $this->receipt('handoff-active', $response);
        // Sequential rejection is not concurrent consume-once or parent-binding proof.
    }

    public function test_handoff_expired_ticket_and_missing_input_do_not_mutate(): void
    {
        $user = $this->account();
        $this->ticket($user->id, ['expires_at' => now()->subMinute()]);
        $before = $this->snapshot();
        $this->request('POST', 'auth/webxr/exchange', ['handoff_token' => self::TICKET])->assertUnprocessable()
            ->assertJsonPath('message', 'WebXR handoff token has expired.');
        $this->request('POST', 'auth/webxr/exchange')->assertUnprocessable()->assertJsonValidationErrors('handoff_token');
        $this->assertSame($before, $this->snapshot());
    }

    #[DataProvider('inactiveStatuses')]
    public function test_inactive_logout_revokes_only_present_bearer_and_business_access_stays_denied(string $status): void
    {
        $user = $this->account();
        $first = $this->login('synthetic-web');
        $second = $this->login('synthetic-android');
        $foreign = $this->account(email: 'foreign-007f@example.invalid')->createToken('synthetic-foreign');
        $user->update(['status' => $status]);
        $before = $this->snapshot(false);
        foreach (['auth/me','profile','vr/sessions/current','vr/webxr/sessions/current'] as $path) {
            $this->request('GET', $path, token: $first)->assertForbidden();
        }
        $this->request('POST', 'vr/webxr/sessions/start', token: $first)->assertForbidden();
        $response = $this->request('POST', 'auth/logout', ['token_id' => $foreign->accessToken->id, 'user_id' => $foreign->accessToken->tokenable_id], $first)
            ->assertOk()->assertExactJson(['success' => true, 'message' => 'Logged out successfully', 'data' => null, 'meta' => null, 'errors' => null]);
        $this->assertNull(PersonalAccessToken::findToken($first));
        $this->assertNotNull(PersonalAccessToken::findToken($second));
        $this->assertNotNull(PersonalAccessToken::findToken($foreign->plainTextToken));
        $this->assertDatabaseCount('personal_access_tokens', 2);
        $this->request('POST', 'auth/logout', token: $first)->assertUnauthorized();
        $this->request('GET', 'auth/me', token: $first)->assertUnauthorized();
        $this->request('GET', 'auth/me', token: $second)->assertForbidden();
        $this->assertSame($before, $this->snapshot(false));
        $this->receipt('inactive-logout', $response);
    }

    public function test_active_password_profile_vr_and_one_token_logout_remain_compatible(): void
    {
        $this->account();
        $first = $this->login('synthetic-web');
        $second = $this->login('synthetic-android');
        foreach (['auth/me','profile','vr/sessions/current'] as $path) $this->request('GET', $path, token: $first)->assertOk();
        $this->request('POST', 'auth/logout', token: $first)->assertOk();
        $this->request('GET', 'auth/me', token: $first)->assertUnauthorized();
        $this->request('GET', 'auth/me', token: $second)->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_missing_or_invalid_logout_bearer_cannot_delete_any_token(): void
    {
        $user = $this->account();
        $valid = $user->createToken('synthetic-other-client');
        $before = $this->snapshot();
        foreach ([null, 'invalid-synthetic-bearer'] as $token) {
            $this->request('POST', 'auth/logout', ['token_id' => $valid->accessToken->id], $token)->assertUnauthorized();
        }
        $this->assertSame($before, $this->snapshot());
    }
}
