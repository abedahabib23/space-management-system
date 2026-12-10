<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use RuntimeException;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $admin = (array) config('auth.seed_admin', []);

        $variables = ['name' => 'ADMIN_NAME', 'email' => 'ADMIN_EMAIL', 'password' => 'ADMIN_PASSWORD'];

        $missing = [];

        foreach ($variables as $key => $variable) {
            if (blank($admin[$key] ?? null)) {
                $missing[] = $variable;
            }
        }

        if ($missing !== []) {
            throw new RuntimeException('AdminSeeder: missing environment variables: '.implode(', ', $missing).'.');
        }

        if (Validator::make(['email' => $admin['email']], ['email' => ['required', 'email', 'max:255']])->fails()) {
            throw new RuntimeException('AdminSeeder: ADMIN_EMAIL is not a valid email address.');
        }

        if (Validator::make(['password' => $admin['password']], ['password' => [Rules\Password::defaults()]])->fails()) {
            throw new RuntimeException('AdminSeeder: ADMIN_PASSWORD does not meet the password policy.');
        }

        $email = Str::lower($admin['email']);

        if (User::withTrashed()->where('email', $email)->exists()) {
            $this->command?->warn('AdminSeeder: a user with the configured admin email already exists; no changes made.');

            return;
        }

        $user = new User([
            'name' => $admin['name'],
            'email' => $email,
            'password' => $admin['password'],
        ]);
        $user->role = UserRole::Admin;
        $user->is_active = true;
        $user->email_verified_at = now();
        $user->save();
    }
}
