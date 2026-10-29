<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Database\Seeders\SceneSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhvrBeImp006fSecureAuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Synthetic-006F-only!';

    private function account(string $status = User::STATUS_ACTIVE, string $role = User::ROLE_STUDENT): User
    {
        return User::create([
            'name' => 'Synthetic 006F', 'email' => 'auth-006f@example.invalid',
            'password' => self::PASSWORD, 'status' => $status, 'role' => $role,
        ]);
    }

    private function dispatch(string $method, string $uri, ?string $token = null, array $body = []): TestResponse
    {
        // Real Sanctum dispatch on every request; no cached test principal or actingAs.
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        return $this->json($method, '/api/v1/'.$uri, $body,
            $token === null ? [] : ['Authorization' => 'Bearer '.$token]);
    }

    private function login(string $password = self::PASSWORD, string $email = 'auth-006f@example.invalid', string $device = 'synthetic-client'): TestResponse
    {
        return $this->dispatch('POST', 'auth/login', null, compact('email', 'password') + ['device_name' => $device]);
    }

    private function credentialError(): array
    {
        return ['success' => false, 'message' => 'The provided credentials are incorrect.',
            'errors' => ['email' => ['The provided credentials are incorrect.']]];
    }

    private function inactiveError(): array
    {
        return ['success' => false, 'message' => 'Account is not active.',
            'data' => null, 'meta' => null, 'errors' => null];
    }

    /** Only digests stay in memory; never emit database rows or bearer values. */
    private function protectedState(): array
    {
        $snapshot = [];
        foreach (DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name") as $table) {
            if ($table->name !== 'personal_access_tokens') {
                $snapshot[$table->name] = hash('sha256', json_encode(DB::table($table->name)->get()));
            }
        }
        return $snapshot;
    }

    private function receipt(string $name, TestResponse $response, array $request): void
    {
        $directory = getenv('PHVR_006F_RECEIPTS');
        if (!$directory) {
            return;
        }
        // Synthetic responses only, with even the disposable bearer removed before writing.
        $body = $response->json();
        if (isset($body['data']['token'])) {
            $body['data']['token'] = '<SYNTHETIC_BEARER_REDACTED>';
        }
        file_put_contents($directory.'/response-'.$name.'.json', json_encode([
            'synthetic_only' => true, 'request' => $request,
            'status' => $response->status(), 'body' => $body,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
    }

    public function test_active_login_me_profile_logout_and_revoked_reuse(): void
    {
        $user = $this->account();
        Log::spy();
        $login = $this->login()->assertOk()->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Login successful')->assertJsonPath('data.user.id', $user->id)
            ->assertJsonStructure(['success', 'message', 'data' => ['user', 'token'], 'meta', 'errors']);
        $token = $login->json('data.token');
        $this->assertIsString($token);
        $stored = PersonalAccessToken::findToken($token);
        $this->assertNotNull($stored);
        $this->assertSame(['*'], $stored->abilities); // Existing token abilities, not a new capability model.
        $this->assertSame(43200, config('sanctum.expiration'));
        $this->assertNull($stored->expires_at);
        $me = $this->dispatch('GET', 'auth/me', $token)->assertOk()->assertJsonPath('data.id', $user->id);
        $this->dispatch('GET', 'profile', $token)->assertOk();
        $this->dispatch('GET', 'vr/sessions/current', $token)->assertOk();
        $logout = $this->dispatch('POST', 'auth/logout', $token)->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'Logged out successfully', 'data' => null, 'meta' => null, 'errors' => null]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $reused = $this->dispatch('GET', 'auth/me', $token)->assertUnauthorized()
            ->assertExactJson(['success' => false, 'message' => 'Unauthenticated.']);
        foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug', 'log'] as $level) {
            Log::shouldNotHaveReceived($level);
        }
        $this->receipt('login-200', $login, ['method' => 'POST', 'path' => '/api/v1/auth/login', 'body' => ['email' => 'auth-006f@example.invalid', 'password' => '<SYNTHETIC_PASSWORD>', 'device_name' => 'synthetic-client']]);
        $this->receipt('me-200', $me, ['method' => 'GET', 'path' => '/api/v1/auth/me', 'authorization' => 'Bearer <REDACTED>']);
        $this->receipt('logout-200', $logout, ['method' => 'POST', 'path' => '/api/v1/auth/logout', 'authorization' => 'Bearer <REDACTED>']);
        $this->receipt('revoked-401', $reused, ['method' => 'GET', 'path' => '/api/v1/auth/me', 'authorization' => 'Bearer <REVOKED>']);
    }

    public static function nonActiveStatuses(): array
    {
        return ['pending' => [User::STATUS_PENDING], 'suspended' => [User::STATUS_SUSPENDED],
            'inactive' => [User::STATUS_INACTIVE], 'unknown fails closed' => ['unknown'], 'case mismatch' => ['ACTIVE']];
    }

    #[DataProvider('nonActiveStatuses')]
    public function test_non_active_credentials_match_unknown_and_wrong_password_without_tokens(string $status): void
    {
        $this->account($status);
        $before = $this->protectedState();
        Log::spy();
        foreach ([[self::PASSWORD, 'auth-006f@example.invalid'], ['wrong-password', 'auth-006f@example.invalid'], [self::PASSWORD, 'absent-006f@example.invalid']] as [$password, $email]) {
            $response = $this->login($password, $email)->assertUnprocessable()->assertExactJson($this->credentialError());
            $this->assertDatabaseCount('personal_access_tokens', 0);
        }
        $this->assertSame($before, $this->protectedState());
        foreach (['info', 'debug', 'warning', 'error', 'notice', 'critical', 'alert', 'emergency', 'log'] as $level) {
            Log::shouldNotHaveReceived($level);
        }
        $this->receipt('credentials-422', $response, ['method' => 'POST', 'path' => '/api/v1/auth/login', 'case' => 'unknown OR wrong password OR non-active; same public envelope']);
    }

    public function test_active_wrong_password_unknown_email_and_invalid_input_issue_no_tokens(): void
    {
        $this->account();
        $this->login('wrong-password')->assertUnprocessable()->assertExactJson($this->credentialError());
        $this->login(self::PASSWORD, 'absent-006f@example.invalid')->assertUnprocessable()->assertExactJson($this->credentialError());
        $validation = $this->dispatch('POST', 'auth/login')->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->receipt('validation-422', $validation, ['method' => 'POST', 'path' => '/api/v1/auth/login', 'body' => new \stdClass()]);
    }

    #[DataProvider('nonActiveStatuses')]
    public function test_disabling_account_rejects_existing_bearer_before_protected_actions(string $status): void
    {
        $user = $this->account();
        $token = $this->login()->assertOk()->json('data.token');
        $this->dispatch('GET', 'auth/me', $token)->assertOk();
        $user->update(['status' => $status]);
        $before = $this->protectedState();
        Log::spy();
        foreach ([['GET', 'auth/me'], ['GET', 'profile'],
            ['GET', 'vr/sessions/current'], ['POST', 'vr/sessions/start'],
            ['GET', 'vr/webxr/sessions/current'], ['POST', 'vr/webxr/sessions/start'],
            ['POST', 'auth/webxr/handoff']] as [$method, $uri]) {
            $response = $this->dispatch($method, $uri, $token)->assertForbidden()->assertExactJson($this->inactiveError());
            $this->assertSame($before, $this->protectedState(), 'Denied request changed non-token database state: '.$uri);
            $this->assertDatabaseCount('personal_access_tokens', 1);
        }
        $currentToken = PersonalAccessToken::findToken($token);
        $this->assertNotNull($currentToken);
        $this->dispatch('POST', 'auth/logout', $token)->assertOk()->assertExactJson([
            'success' => true, 'message' => 'Logged out successfully', 'data' => null, 'meta' => null, 'errors' => null,
        ]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $currentToken->id]);
        $this->assertNull(PersonalAccessToken::findToken($token));
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->dispatch('GET', 'auth/me', $token)->assertUnauthorized();
        $this->assertSame($before, $this->protectedState());

        $user->update(['status' => User::STATUS_ACTIVE]);
        $reactivatedState = $this->protectedState();
        $this->dispatch('GET', 'auth/me', $token)->assertUnauthorized();
        $this->dispatch('POST', 'auth/logout', $token)->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertSame($reactivatedState, $this->protectedState());
        foreach (['info', 'debug', 'warning', 'error', 'notice', 'critical', 'alert', 'emergency', 'log'] as $level) {
            Log::shouldNotHaveReceived($level);
        }
        $this->receipt('inactive-403', $response, ['method' => 'POST', 'path' => '/api/v1/auth/webxr/handoff', 'authorization' => 'Bearer <DISABLED_ACCOUNT>']);
    }

    public function test_absent_invalid_stale_and_expired_bearers_are_unauthorized(): void
    {
        $user = $this->account();
        $stale = $user->createToken('synthetic-stale');
        $plain = $stale->plainTextToken;
        $stale->accessToken->delete();
        $expired = $user->createToken('synthetic-expired', ['*'], now()->subMinute())->plainTextToken;
        $old = $user->createToken('synthetic-old');
        $old->accessToken->forceFill(['created_at' => now()->subDays(31)])->save();
        foreach ([null, 'invalid-synthetic-bearer', $plain, $expired, $old->plainTextToken] as $token) {
            $this->dispatch('GET', 'auth/me', $token)->assertUnauthorized()->assertExactJson(['success' => false, 'message' => 'Unauthenticated.']);
            $this->dispatch('POST', 'vr/webxr/sessions/start', $token)->assertUnauthorized();
        }
        $this->assertDatabaseCount('vr_sessions', 0);
    }

    public function test_two_clients_have_distinct_tokens_and_logout_revokes_only_current_token(): void
    {
        $this->account();
        $first = $this->login(device: 'synthetic-web')->assertOk()->json('data.token');
        $second = $this->login(device: 'synthetic-android')->assertOk()->json('data.token');
        $this->assertNotSame($first, $second);
        $this->assertDatabaseCount('personal_access_tokens', 2);
        $this->dispatch('POST', 'auth/logout', $first)->assertOk();
        $this->dispatch('GET', 'auth/me', $first)->assertUnauthorized();
        $this->dispatch('GET', 'auth/me', $second)->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_persisted_status_is_authoritative_for_default_and_stale_session_principals(): void
    {
        $user = User::create(['name' => 'Synthetic default', 'email' => 'default-006f@example.invalid', 'password' => self::PASSWORD]);
        $this->assertNull($user->getRawOriginal('status'));
        $this->assertSame(User::STATUS_ACTIVE, $user->fresh()->status);
        $this->actingAs($user)->getJson('/api/v1/auth/me')->assertOk();
        $user->refresh();
        User::whereKey($user->id)->update(['status' => User::STATUS_SUSPENDED]);
        $this->assertSame(User::STATUS_ACTIVE, $user->status); // Deliberately stale authenticated instance.
        $before = $this->protectedState();
        $this->actingAs($user)->postJson('/api/v1/vr/webxr/sessions/start')->assertForbidden()->assertExactJson($this->inactiveError());
        $this->assertSame($before, $this->protectedState());
    }

    public function test_deleted_persisted_account_cannot_use_a_stale_session_principal(): void
    {
        $user = $this->account();
        User::whereKey($user->id)->delete();
        $this->actingAs($user)->getJson('/api/v1/auth/me')->assertForbidden()->assertExactJson($this->inactiveError());
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_disabled_bound_session_requests_never_mutate_but_missing_binding_remains_404(): void
    {
        $user = $this->account();
        $token = $this->login()->assertOk()->json('data.token');
        $foreign = User::create(['name' => 'Synthetic foreign', 'email' => 'foreign-006f@example.invalid',
            'password' => self::PASSWORD, 'status' => User::STATUS_ACTIVE]);
        $module = \App\Models\TrainingModule::create(['title' => 'Synthetic bound fixture', 'slug' => 'synthetic-bound-006f', 'is_active' => true]);
        $sessions = [];
        foreach ([$user, $foreign] as $owner) {
            // Unverified inert fixture only: no scene unlock, readiness, accepted evidence or score.
            $sessions[] = \App\Models\VrSession::create(['user_id' => $owner->id, 'training_module_id' => $module->id,
                'platform' => 'webxr', 'session_status' => 'interrupted', 'started_at' => now(), 'progress_percentage' => 0]);
        }
        $user->update(['status' => User::STATUS_SUSPENDED]);
        $before = $this->protectedState();
        foreach ($sessions as $session) {
            foreach (['events', 'step-complete', 'finish', 'interrupt'] as $action) {
                $this->dispatch('POST', 'vr/webxr/sessions/'.$session->id.'/'.$action, $token)
                    ->assertForbidden()->assertExactJson($this->inactiveError());
                $this->assertSame($before, $this->protectedState());
            }
        }
        $this->dispatch('POST', 'vr/webxr/sessions/999999/finish', $token)->assertNotFound();
        $this->assertSame($before, $this->protectedState());
    }

    public static function roles(): array
    {
        return ['super admin' => [User::ROLE_SUPER_ADMIN, 200], 'admin' => [User::ROLE_ADMIN, 200],
            'instructor' => [User::ROLE_INSTRUCTOR, 200], 'student' => [User::ROLE_STUDENT, 403]];
    }

    #[DataProvider('roles')]
    public function test_active_role_policies_remain_and_disabled_roles_are_denied(string $role, int $expected): void
    {
        $user = $this->account(role: $role);
        $token = $this->login()->assertOk()->json('data.token');
        $this->dispatch('GET', 'admin/dashboard/summary', $token)->assertStatus($expected);
        $user->update(['status' => User::STATUS_SUSPENDED]);
        $this->dispatch('GET', 'admin/dashboard/summary', $token)->assertForbidden()->assertExactJson($this->inactiveError());
    }

    public function test_login_throttle_still_allows_ten_attempts_then_rejects_eleventh(): void
    {
        $this->account();
        for ($i = 0; $i < 10; $i++) {
            $this->login('wrong-password')->assertUnprocessable();
        }
        $limited = $this->login('wrong-password')->assertStatus(429)->assertHeaderMissing('Retry-After');
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->receipt('throttled-429', $limited, ['method' => 'POST', 'path' => '/api/v1/auth/login', 'case' => 'eleventh attempt in same throttle window']);
    }

    public function test_canonical_scene_definitions_remain_thirteen_scenes_and_sixty_seven_steps(): void
    {
        // Read the definitions, never execute a seeder or grant readiness/evidence.
        $scenes = (new \ReflectionMethod(SceneSeeder::class, 'getSceneData'))->invoke(new SceneSeeder(), 1, 2);
        $slugs = array_column(config('production_path.scenes'), 'slug');
        $canonical = array_values(array_filter($scenes, fn ($scene) => in_array($scene['slug'], $slugs, true)));
        $this->assertCount(21, $scenes); // Q also contains non-production-path definitions.
        $this->assertCount(13, $slugs);
        $this->assertCount(13, $canonical);
        $this->assertSame(67, array_sum(array_map(fn ($scene) => count($scene['steps']), $canonical)));
        $this->assertDatabaseCount('vr_sessions', 0);
    }
}
