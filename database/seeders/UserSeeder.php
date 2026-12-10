<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo staff (local only): two active Employees and one deactivated Employee.
 * The Admin comes from AdminSeeder (.env). Demo staff use the UserFactory's default password.
 */
class UserSeeder extends Seeder
{
    /**
     * @var list<array{name: string, email: string, active: bool}>
     */
    private const STAFF = [
        ['name' => 'Lina Haddad', 'email' => 'lina@demo.test', 'active' => true],
        ['name' => 'Omar Saleh', 'email' => 'omar@demo.test', 'active' => true],
        ['name' => 'Rami Nasser', 'email' => 'rami@demo.test', 'active' => false],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('UserSeeder: demo data is never seeded in production.');

            return;
        }

        foreach (self::STAFF as $staff) {
            if (User::withTrashed()->where('email', $staff['email'])->exists()) {
                continue;
            }

            $factory = User::factory()->employee();

            ($staff['active'] ? $factory : $factory->inactive())->create([
                'name' => $staff['name'],
                'email' => $staff['email'],
            ]);
        }
    }
}
