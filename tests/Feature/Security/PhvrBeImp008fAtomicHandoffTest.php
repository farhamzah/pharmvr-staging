<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Models\WebxrHandoffToken;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhvrBeImp008fAtomicHandoffTest extends TestCase
{
    use RefreshDatabase;

    private const TICKET = 'synthetic-008f-ticket';

    private function user(string $status = User::STATUS_ACTIVE, string $email = 'atomic-008f@example.invalid'): User
    {
        return User::create(['name' => 'Synthetic 008F', 'email' => $email, 'password' => 'Synthetic-008F-only!',
            'role' => User::ROLE_STUDENT, 'status' => $status]);
    }

    private function ticket(User $user, string $plain = self::TICKET, array $extra = []): WebxrHandoffToken
    {
        return WebxrHandoffToken::create($extra + ['user_id' => $user->id, 'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addSeconds(120)]);
    }

    private function exchange(string $plain = self::TICKET, array $extra = [])
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        return $this->postJson('/api/v1/auth/webxr/exchange', ['handoff_token' => $plain] + $extra);
    }

    private function state(array $except = []): array
    {
        $state = [];
        foreach (DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name") as $table) {
            if (!in_array($table->name, $except, true)) {
                $state[$table->name] = hash('sha256', json_encode(DB::table($table->name)->get()));
            }
        }
        return $state; // Digests stay in memory; no learner rows or token values exported.
    }

    private function denial(string $message): array
    {
        return ['success' => false, 'message' => $message, 'data' => null, 'meta' => null, 'errors' => null];
    }

    public function test_valid_exchange_is_one_transaction_and_replay_cannot_mint_again(): void
    {
        $user = $this->user();
        $ticket = $this->ticket($user);
        $outerLevel = DB::transactionLevel();
        $issuanceLevel = null;
        PersonalAccessToken::creating(function () use (&$issuanceLevel) { $issuanceLevel = DB::transactionLevel(); });
        $beforeBusiness = $this->state(['personal_access_tokens', 'webxr_handoff_tokens']);
        $response = $this->exchange()->assertOk()->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.token_type', 'Bearer')->assertJsonPath('message', 'WebXR handoff token exchanged.');
        $this->assertGreaterThan($outerLevel, $issuanceLevel);
        $this->assertSame($outerLevel, DB::transactionLevel());
        $issued = PersonalAccessToken::findToken($response->json('data.token'));
        $this->assertSame($user->id, $issued->tokenable_id);
        $this->assertSame(['*'], $issued->abilities);
        $this->assertNotNull($ticket->fresh()->used_at);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $after = $this->state();
        $this->exchange()->assertUnprocessable()->assertExactJson($this->denial('WebXR handoff token has already been used.'));
        $this->assertSame($after, $this->state());
        $this->assertSame($beforeBusiness, $this->state(['personal_access_tokens', 'webxr_handoff_tokens']));
    }

    public static function failureModes(): array
    {
        return ['insert exception' => ['creating'], 'post insert exception' => ['created'], 'cancelled insert' => ['cancelled']];
    }

    #[DataProvider('failureModes')]
    public function test_issuance_failure_rolls_back_consumption_and_any_insert(string $mode): void
    {
        $ticket = $this->ticket($this->user());
        $before = $this->state();
        if ($mode === 'cancelled') {
            PersonalAccessToken::creating(static fn () => false);
        } else {
            PersonalAccessToken::{$mode}(static function () {
                throw new QueryException('sqlite', 'synthetic insertion failure ?', ['synthetic-private-binding'], new \RuntimeException('synthetic failure'));
            });
        }
        $this->exchange()->assertStatus(500)->assertJsonPath('success', false)->assertJsonPath('message', 'Internal Server Error.');
        $this->assertNull($ticket->fresh()->used_at);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertSame($before, $this->state());
    }

    public static function databaseExceptionTypes(): array
    {
        return ['query exception' => ['query'], 'PDO exception' => ['pdo'], 'deadlock exception class' => ['deadlock']];
    }

    #[DataProvider('databaseExceptionTypes')]
    public function test_database_exception_reaches_pipeline_without_sensitive_bindings_in_body_or_log(string $type): void
    {
        $user = $this->user();
        $ticket = $this->ticket($user);
        config(['app.debug' => true]); // Tests worst-case existing error renderer, no config file edit.
        $hash = $ticket->token_hash;
        PersonalAccessToken::creating(static function () use ($hash, $user, $type) {
            $detail = 'synthetic driver detail '.self::TICKET.' '.$hash.' '.$user->email;
            // Class/redaction fault injection only, code 0: NOT an actual deadlock or commit failure.
            if ($type === 'pdo') throw new \PDOException($detail);
            if ($type === 'deadlock') throw new \Illuminate\Database\DeadlockException($detail);
            throw new QueryException('sqlite', 'synthetic SQL ? ?', [$hash, $user->email], new \RuntimeException($detail));
        });
        Log::spy();
        $response = $this->exchange()->assertStatus(500);
        foreach ([self::TICKET, $hash, $user->email, 'synthetic SQL', 'synthetic driver detail'] as $sensitive) {
            $this->assertStringNotContainsString($sensitive, $response->getContent());
        }
        Log::shouldHaveReceived('error')->once()->withArgs(function ($message, $context) use ($hash, $user) {
            $exception = $context['exception'] ?? null;
            $rendered = $message.' '.(string) $exception;
            return $exception instanceof QueryException && !str_contains($rendered, self::TICKET)
                && !str_contains($rendered, $hash) && !str_contains($rendered, $user->email)
                && $exception->getBindings() === [];
        });
        $this->assertNull($ticket->fresh()->used_at);
    }

    public static function invalidTickets(): array
    {
        return ['unknown' => ['unknown', 'Invalid WebXR handoff token.'],
            'used' => ['used', 'WebXR handoff token has already been used.'],
            'expired' => ['expired', 'WebXR handoff token has expired.']];
    }

    #[DataProvider('invalidTickets')]
    public function test_denied_ticket_categories_preserve_exact_contract_and_all_state(string $kind, string $message): void
    {
        $user = $this->user();
        if ($kind !== 'unknown') $this->ticket($user, extra: $kind === 'used' ? ['used_at' => now()] : ['expires_at' => now()->subSecond()]);
        $before = $this->state();
        Log::spy();
        $this->exchange()->assertUnprocessable()->assertExactJson($this->denial($message));
        $this->assertSame($before, $this->state());
        foreach (['error','warning','info','debug','notice','critical','alert','emergency','log'] as $level) Log::shouldNotHaveReceived($level);
    }

    public function test_malformed_input_never_creates_token_or_consumes_ticket(): void
    {
        $this->ticket($this->user());
        $before = $this->state();
        foreach ([[], ['handoff_token' => []], ['handoff_token' => '']] as $body) {
            $this->postJson('/api/v1/auth/webxr/exchange', $body)->assertUnprocessable()->assertJsonValidationErrors('handoff_token');
        }
        $this->assertSame($before, $this->state());
    }

    public static function inactiveStatuses(): array
    {
        return ['pending' => [User::STATUS_PENDING], 'suspended' => [User::STATUS_SUSPENDED], 'inactive' => [User::STATUS_INACTIVE]];
    }

    #[DataProvider('inactiveStatuses')]
    public function test_inactive_ticket_is_not_consumed_and_can_expire_without_issuance(string $status): void
    {
        $user = $this->user($status);
        $ticket = $this->ticket($user);
        $before = $this->state();
        $this->exchange()->assertUnprocessable()->assertExactJson($this->denial('Invalid WebXR handoff token.'));
        $this->assertSame($before, $this->state());
        $this->assertNull($ticket->fresh()->used_at);
        $this->travelTo(now()->addSeconds(121));
        $this->exchange()->assertUnprocessable()->assertExactJson($this->denial('WebXR handoff token has expired.'));
        $this->assertSame($before, $this->state());
    }

    public function test_deleted_user_cannot_exchange_cascaded_ticket(): void
    {
        $user = $this->user();$this->ticket($user);$user->delete();
        $before = $this->state();
        $this->exchange()->assertUnprocessable()->assertExactJson($this->denial('Invalid WebXR handoff token.'));
        $this->assertSame($before, $this->state());
    }

    public function test_different_tickets_bind_to_their_own_users_and_preserve_other_tokens(): void
    {
        $first = $this->user();$second = $this->user(email: 'other-008f@example.invalid');
        $a = $this->ticket($first);$b = $this->ticket($second, 'synthetic-second-ticket');
        $old = $first->createToken('synthetic-other-device');$foreign = $second->createToken('synthetic-foreign');
        $before = $this->state(['personal_access_tokens','webxr_handoff_tokens']);
        $one = $this->exchange(extra: ['user_id' => $second->id])->assertOk()->assertJsonPath('data.user.id', $first->id);
        $this->assertNull($b->fresh()->used_at);
        $two = $this->exchange('synthetic-second-ticket', ['user_id' => $first->id])->assertOk()->assertJsonPath('data.user.id', $second->id);
        $this->assertNotSame($one->json('data.token'), $two->json('data.token'));
        $this->assertSame($first->id, PersonalAccessToken::findToken($one->json('data.token'))->tokenable_id);
        $this->assertSame($second->id, PersonalAccessToken::findToken($two->json('data.token'))->tokenable_id);
        $this->assertNotNull(PersonalAccessToken::findToken($old->plainTextToken));
        $this->assertNotNull(PersonalAccessToken::findToken($foreign->plainTextToken));
        $this->assertDatabaseCount('personal_access_tokens', 4);
        $this->assertSame($before, $this->state(['personal_access_tokens','webxr_handoff_tokens']));
    }

    public function test_expiry_is_rechecked_after_user_lookup_delay_before_consumption(): void
    {
        $user = $this->user();$ticket = $this->ticket($user);
        $before = $this->state();$changed = false;
        User::retrieved(function ($loaded) use ($user, &$changed) {
            if (!$changed && $loaded->id === $user->id) { $changed = true; $this->travelTo(now()->addSeconds(121)); }
        });
        $this->exchange()->assertUnprocessable()->assertExactJson($this->denial('WebXR handoff token has expired.'));
        $this->assertSame($before, $this->state());
        $this->assertNull($ticket->fresh()->used_at);
    }

    public static function staleStates(): array
    {
        return ['used' => ['used','WebXR handoff token has already been used.'],
            'expiry' => ['expiry','WebXR handoff token has expired.'],
            'owner' => ['owner','Invalid WebXR handoff token.']];
    }

    #[DataProvider('staleStates')]
    public function test_conditional_consume_rejects_stale_snapshot_without_new_bearer(string $kind, string $message): void
    {
        // Deterministic same-connection fault/interleaving, NOT native lock/concurrency evidence.
        $user = $this->user();$foreign = $this->user(email: 'foreign-008f@example.invalid');
        $ticket = $this->ticket($user);$changed = false;$interleaved = null;
        WebxrHandoffToken::retrieved(function ($loaded) use ($ticket, $foreign, $kind, &$changed, &$interleaved) {
            if ($changed || $loaded->id !== $ticket->id) return;
            $changed = true;
            $update = match ($kind) { 'used' => ['used_at' => now()], 'expiry' => ['expires_at' => now()->subSecond()], 'owner' => ['user_id' => $foreign->id] };
            DB::table('webxr_handoff_tokens')->where('id', $ticket->id)->update($update);
            $interleaved = $this->state();
        });
        $this->exchange()->assertUnprocessable()->assertExactJson($this->denial($message));
        $this->assertTrue($changed);
        $this->assertSame($interleaved, $this->state());
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
