<?php

namespace Tests\Feature\Database;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class AdminSeederTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, string|null>  $overrides
     */
    private function configureAdmin(array $overrides = []): void
    {
        config(['auth.seed_admin' => array_merge([
            'name' => 'Site Admin',
            'email' => 'admin@example.com',
            'password' => 'admin-secret-1',
        ], $overrides)]);
    }

    public function test_seeder_creates_active_verified_admin(): void
    {
        $this->configureAdmin();

        $this->seed(AdminSeeder::class);

        $this->assertSame(1, User::count());

        $admin = User::first();

        $this->assertSame('Site Admin', $admin->name);
        $this->assertSame('admin@example.com', $admin->email);
        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check('admin-secret-1', $admin->password));
    }

    public function test_seeder_is_idempotent_and_does_not_change_existing_admin(): void
    {
        $this->configureAdmin();
        $this->seed(AdminSeeder::class);

        $this->configureAdmin(['password' => 'another-secret-2']);
        $this->seed(AdminSeeder::class);

        $this->assertSame(1, User::count());
        $this->assertTrue(Hash::check('admin-secret-1', User::first()->password));
    }

    public function test_seeder_stores_email_in_lowercase(): void
    {
        $this->configureAdmin(['email' => 'Admin@Example.COM']);

        $this->seed(AdminSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'admin@example.com']);
    }

    public function test_seeder_fails_when_values_are_missing(): void
    {
        $this->configureAdmin(['email' => null, 'password' => '']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ADMIN_EMAIL, ADMIN_PASSWORD');

        $this->seed(AdminSeeder::class);
    }

    public function test_seeder_fails_for_weak_password(): void
    {
        $this->configureAdmin(['password' => 'short']);

        try {
            $this->seed(AdminSeeder::class);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ADMIN_PASSWORD does not meet the password policy.', $e->getMessage());
        }

        $this->assertSame(0, User::count());
    }

    public function test_seeder_fails_for_invalid_email(): void
    {
        $this->configureAdmin(['email' => 'not-an-email']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ADMIN_EMAIL is not a valid email address.');

        $this->seed(AdminSeeder::class);
    }

    public function test_database_seeder_creates_the_admin_and_no_breeze_test_user(): void
    {
        $this->configureAdmin();

        $this->seed();

        // Outside production the demo staff come too (DemoSeederTest); there is still one Admin.
        $this->assertSame(1, User::where('role', UserRole::Admin->value)->count());
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
        $this->assertDatabaseHas('users', ['email' => 'admin@example.com', 'role' => UserRole::Admin->value]);
    }
}
