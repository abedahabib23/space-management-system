<?php

namespace Tests\Feature\Database;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserRoleColumnsTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_users_default_to_active_employee(): void
    {
        DB::table('users')->insert([
            'name' => 'Raw User',
            'email' => 'raw@example.com',
            'password' => 'not-a-real-hash',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::where('email', 'raw@example.com')->firstOrFail();

        $this->assertSame(UserRole::Employee, $user->role);
        $this->assertTrue($user->is_active);
    }
}
