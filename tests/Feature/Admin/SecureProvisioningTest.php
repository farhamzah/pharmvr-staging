<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\VrDevice;
use App\Models\VrPairing;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\VrSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\AiSeeder;
use Database\Seeders\DummyCategorySeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecureProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_seeders_never_change_existing_accounts(): void
    {
        $user = User::factory()->create();
        $before = $user->fresh()->getAttributes();
        foreach ([AdminUserSeeder::class, UserSeeder::class, VrSeeder::class] as $seeder) {
            try {
                $this->seed($seeder);
                $this->fail('Legacy seeding must fail closed.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('disabled', $exception->getMessage());
            }
        }
        $this->assertTrue($before === $user->fresh()->getAttributes(), 'Account attributes must remain unchanged.');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('vr_sessions', 0);
        $this->assertDatabaseCount('vr_pairings', 0);
    }

    public function test_demo_seeders_reject_production_and_staging_before_writes(): void
    {
        foreach (['production', 'staging'] as $environment) {
            $this->app->instance('env', $environment);
            foreach ([DatabaseSeeder::class, ContentSeeder::class, AiSeeder::class, DummyCategorySeeder::class] as $seeder) {
                try {
                    app($seeder)->run();
                    $this->fail('Unsafe environment must fail closed.');
                } catch (\RuntimeException $exception) {
                    $this->assertStringContainsString('restricted', $exception->getMessage());
                }
            }
        }
        $this->app->instance('env', 'testing');
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('training_modules', 0);
    }

    public function test_rbac_reseeding_does_not_promote_an_existing_admin(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->seed(RbacSeeder::class);
        $this->assertFalse($user->fresh()->hasRole(User::ROLE_SUPER_ADMIN));
        $this->assertFalse($user->fresh()->hasRole('super-admin'));
        $this->assertSame(User::ROLE_ADMIN, $user->fresh()->role);
    }

    public function test_factories_generate_distinct_credentials(): void
    {
        $one = User::factory()->make();
        $two = User::factory()->make();
        $this->assertNotSame($one->password, $two->password);
        $this->assertNotSame(VrDevice::factory()->make()->device_token_hash, VrDevice::factory()->make()->device_token_hash);
        $this->assertNotSame(VrPairing::factory()->make()->pairing_code_hash, VrPairing::factory()->make()->pairing_code_hash);
    }

    public function test_noninteractive_provisioning_is_rejected(): void
    {
        $this->artisan('studio:provision-admin', ['--no-interaction' => true])->assertExitCode(1);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_confirmation_defaults_to_no(): void
    {
        $this->artisan('studio:provision-admin')
            ->expectsConfirmation('Create a NEW super administrator in the currently configured database?', 'no')
            ->assertExitCode(1);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_missing_roles_cannot_provision_an_account(): void
    {
        $this->artisan('studio:provision-admin')
            ->expectsConfirmation('Create a NEW super administrator in the currently configured database?', 'yes')
            ->assertExitCode(1);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_existing_account_password_and_roles_are_preserved(): void
    {
        $this->seed(RbacSeeder::class);
        $user = User::factory()->create(['email' => 'existing@example.test']);
        $before = $user->fresh()->getAttributes();
        $this->artisan('studio:provision-admin')
            ->expectsConfirmation('Create a NEW super administrator in the currently configured database?', 'yes')
            ->expectsQuestion('Administrator name', 'Existing Test')
            ->expectsQuestion('Administrator email', $user->email)
            ->assertExitCode(1);
        $this->assertTrue($before === $user->fresh()->getAttributes(), 'Account attributes must remain unchanged.');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_mismatched_password_does_not_create_an_account(): void
    {
        $this->seed(RbacSeeder::class);
        $this->artisan('studio:provision-admin')
            ->expectsConfirmation('Create a NEW super administrator in the currently configured database?', 'yes')
            ->expectsQuestion('Administrator name', 'Isolated Operator')
            ->expectsQuestion('Administrator email', 'operator@example.test')
            ->expectsQuestion('New password (at least 16 characters)', Str::random(32).'!9')
            ->expectsQuestion('Confirm new password', Str::random(32).'!9')
            ->assertExitCode(1);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_explicit_provisioning_hashes_generated_secret_and_audits_without_it(): void
    {
        $this->seed(RbacSeeder::class);
        $password = Str::random(32).'!9';
        $this->artisan('studio:provision-admin')
            ->expectsConfirmation('Create a NEW super administrator in the currently configured database?', 'yes')
            ->expectsQuestion('Administrator name', 'Isolated Operator')
            ->expectsQuestion('Administrator email', 'operator@example.test')
            ->expectsQuestion('New password (at least 16 characters)', $password)
            ->expectsQuestion('Confirm new password', $password)
            ->doesntExpectOutputToContain($password)
            ->assertExitCode(0);
        $user = User::sole();
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertTrue($user->hasRole(User::ROLE_SUPER_ADMIN));
        $this->assertTrue($user->hasRole('super-admin'));
        $this->assertFalse($user->can_bypass_prerequisites);
        $audit = AuditLog::all()->toJson();
        $this->assertStringNotContainsString($password, $audit);
        $this->assertStringNotContainsString($user->password, $audit);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Studio administrator provisioned via local console']);
    }

    public function test_hidden_input_failure_aborts_without_fallback(): void
    {
        $this->seed(RbacSeeder::class);
        $command = new class extends \App\Console\Commands\ProvisionStudioAdmin {
            public function secret($question, $fallback = true)
            {
                \PHPUnit\Framework\Assert::assertFalse($fallback);
                throw new \RuntimeException('Hidden input unavailable');
            }
        };
        app(\Illuminate\Contracts\Console\Kernel::class)->registerCommand($command);
        $this->artisan('studio:provision-admin')
            ->expectsConfirmation('Create a NEW super administrator in the currently configured database?', 'yes')
            ->expectsQuestion('Administrator name', 'Isolated Operator')
            ->expectsQuestion('Administrator email', 'operator@example.test')
            ->assertExitCode(1);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_short_password_is_rejected(): void
    {
        $this->seed(RbacSeeder::class);
        $password = Str::random(6).'!9';
        $this->artisan('studio:provision-admin')
            ->expectsConfirmation('Create a NEW super administrator in the currently configured database?', 'yes')
            ->expectsQuestion('Administrator name', 'Isolated Operator')
            ->expectsQuestion('Administrator email', 'operator@example.test')
            ->expectsQuestion('New password (at least 16 characters)', $password)
            ->expectsQuestion('Confirm new password', $password)
            ->assertExitCode(1);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_audit_failure_rolls_back_account_creation(): void
    {
        $this->seed(RbacSeeder::class);
        AuditLog::creating(function (): void { throw new \RuntimeException('Simulated audit failure'); });
        $password = Str::random(32).'!9';
        $this->artisan('studio:provision-admin')
            ->expectsConfirmation('Create a NEW super administrator in the currently configured database?', 'yes')
            ->expectsQuestion('Administrator name', 'Isolated Operator')
            ->expectsQuestion('Administrator email', 'operator@example.test')
            ->expectsQuestion('New password (at least 16 characters)', $password)
            ->expectsQuestion('Confirm new password', $password)
            ->assertExitCode(1);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('role_user', 0);
    }

}
