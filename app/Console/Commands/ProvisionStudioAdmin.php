<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class ProvisionStudioAdmin extends Command
{
    protected $signature = 'studio:provision-admin';

    protected $description = 'Explicitly create a new Studio administrator using hidden password prompts';

    public function handle(): int
    {
        if (!$this->input->isInteractive()) {
            $this->error('Interactive provisioning is required. No account was changed.');
            return self::FAILURE;
        }

        if (!$this->confirm('Create a NEW super administrator in the currently configured database?', false)) {
            return self::FAILURE;
        }

        $roles = [User::ROLE_SUPER_ADMIN, 'super-admin'];
        if (Role::whereIn('name', $roles)->count() !== count($roles)) {
            $this->error('Required RBAC roles are missing. Review and run RbacSeeder before provisioning.');
            return self::FAILURE;
        }

        $name = $this->ask('Administrator name');
        $email = $this->ask('Administrator email');
        if (Validator::make(compact('name', 'email'), [
            'name' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
        ])->fails()) {
            $this->error('Invalid name/email or an account already exists. Existing accounts cannot be changed here.');
            return self::FAILURE;
        }

        try {
            // Never fall back to visible input when terminal hiding is unavailable.
            $password = $this->secret('New password (at least 16 characters)', false);
            $confirmation = $this->secret('Confirm new password', false);
        } catch (\RuntimeException $exception) {
            $this->error('Hidden password input is unavailable. No account was changed.');
            return self::FAILURE;
        }

        if (Validator::make(['password' => $password, 'password_confirmation' => $confirmation], [
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(16)->letters()->numbers()->symbols()],
        ])->fails() || strlen((string) $password) > 72) {
            $this->error('Passwords must match and contain 16–72 characters, letters, numbers and symbols (maximum 72 bytes).');
            return self::FAILURE;
        }

        $hash = Hash::make($password);
        unset($password, $confirmation);
        try {
            DB::transaction(function () use ($name, $email, $hash, $roles): void {
                // create, never updateOrCreate: a concurrent duplicate must also fail closed.
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => $hash,
                    'role' => User::ROLE_SUPER_ADMIN,
                    'status' => User::STATUS_ACTIVE,
                    'can_bypass_prerequisites' => false,
                ]);
                foreach ($roles as $role) {
                    $user->assignRole($role);
                }
                AuditLog::create([
                    'action' => 'Studio administrator provisioned via local console',
                    'model_type' => User::class,
                    'model_id' => $user->id,
                    'new_values' => ['role' => User::ROLE_SUPER_ADMIN, 'source' => 'local_console'],
                ]);
            });
        } catch (\Throwable $exception) {
            // Do not echo/log SQL bindings or password hashes from an exception.
            $this->error('Provisioning failed; the transaction was rolled back. Review database/RBAC configuration securely.');
            return self::FAILURE;
        }

        $this->info('New administrator created. No existing account was modified.');
        return self::SUCCESS;
    }
}
