<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateSuperAdmin extends Command
{
    protected $signature = 'kss:create-super-admin';

    protected $description = 'Create the first Super Admin account (refuses if one already exists)';

    public function handle(): int
    {
        $role = Role::where('slug', 'super-admin')->first();

        if (! $role) {
            $this->error('The super-admin role is missing. Run: php artisan db:seed');

            return self::FAILURE;
        }

        if ($role->users()->exists()) {
            $this->error('A Super Admin already exists. This command only creates the first one.');

            return self::FAILURE;
        }

        $name = $this->ask('Full name');
        $username = $this->ask('Username (letters, numbers, dot, dash, underscore)');
        $email = $this->ask('Email (optional, press Enter to skip)');
        $password = $this->secret('Password (at least 12 characters)');
        $confirmation = $this->secret('Confirm password');

        $validator = Validator::make(
            [
                'name' => $name,
                'username' => $username,
                'email' => $email ?: null,
                'password' => $password,
                'password_confirmation' => $confirmation,
            ],
            [
                'name' => ['required', 'string', 'max:255'],
                'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
                'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()],
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $data = $validator->validated();

        DB::transaction(function () use ($data, $role) {
            $user = User::create([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'] ?? null,
                'password' => $data['password'],
            ]);

            $user->roles()->attach($role->id);

            AuditLog::create([
                'action' => 'user.super_admin_created',
                'auditable_type' => User::class,
                'auditable_id' => $user->id,
                'new_values' => ['username' => $user->username],
                'source' => 'system',
            ]);
        });

        $this->info("Super Admin '{$data['username']}' created.");

        return self::SUCCESS;
    }
}