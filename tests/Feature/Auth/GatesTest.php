<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GatesTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('adminAbilities')]
    public function test_admin_is_allowed(string $ability): void
    {
        $admin = User::factory()->admin()->create();

        $this->assertTrue(Gate::forUser($admin)->allows($ability));
    }

    #[DataProvider('adminAbilities')]
    public function test_employee_is_denied(string $ability): void
    {
        $employee = User::factory()->employee()->create();

        $this->assertTrue(Gate::forUser($employee)->denies($ability));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function adminAbilities(): array
    {
        return [
            'manage-staff' => ['manage-staff'],
            'manage-plans' => ['manage-plans'],
            'toggle-subscriber' => ['toggle-subscriber'],
            'cancel-subscription' => ['cancel-subscription'],
            'void-payment' => ['void-payment'],
            'view-payment-totals' => ['view-payment-totals'],
        ];
    }
}
