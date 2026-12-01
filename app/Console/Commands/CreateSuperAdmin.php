<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Securely creates the initial Super Admin. No password is ever hardcoded.
 */
#[Signature('app:create-super-admin {--name= : Full name} {--email= : Login email} {--generate : Generate a temporary password instead of prompting}')]
#[Description('Create a Super Admin account (prompts for a password or generates a temporary one).')]
class CreateSuperAdmin extends Command
{
    public function handle(): int
    {
        $role = Role::query()->where('slug', Permissions::SUPER_ADMIN)->first();

        if ($role === null) {
            $this->error('Roles are not seeded. Run: php artisan db:seed');

            return self::FAILURE;
        }

        $name = $this->option('name') ?: $this->ask('Full name');
        $email = $this->option('email') ?: $this->ask('Email');
        $generated = (bool) $this->option('generate') || ! $this->input->isInteractive();
        $password = $generated ? Str::password(16, symbols: false) : $this->secret('Password (min 8, mixed case, number)');

        $validator = Validator::make(compact('name', 'email', 'password'), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::min(8)->letters()->mixedCase()->numbers()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'is_active' => true,
            'must_change_password' => $generated,
        ]);
        $user->roles()->attach($role->id);

        $this->info("Super Admin {$email} created.");

        if ($generated) {
            $this->warn("Temporary password (shown once, must be changed at first login): {$password}");
        }

        return self::SUCCESS;
    }
}
