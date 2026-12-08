<?php

namespace Tests\Feature\Staff;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\StaffService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'New Employee',
            'email' => 'new.employee@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ], $overrides);
    }

    public function test_employee_can_not_access_staff_management(): void
    {
        $employee = User::factory()->employee()->create();
        $target = User::factory()->employee()->create();

        $this->actingAs($employee)->get('/staff')->assertForbidden();
        $this->actingAs($employee)->get('/staff/create')->assertForbidden();

        $this->actingAs($employee)->post('/staff', $this->validPayload())->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'new.employee@example.com']);

        $this->actingAs($employee)->patch("/staff/{$target->id}/deactivate")->assertForbidden();
        $this->assertTrue($target->fresh()->is_active);
    }

    public function test_employee_can_still_use_dashboard_and_profile(): void
    {
        $employee = User::factory()->employee()->create();

        $this->actingAs($employee)->get(route('dashboard'))->assertOk();
        $this->actingAs($employee)->get(route('profile.edit'))->assertOk();
    }

    public function test_admin_can_view_staff_index_and_create_form(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->employee()->create();

        $this->actingAs($admin)
            ->get(route('staff.index'))
            ->assertOk()
            ->assertViewIs('staff.index')
            ->assertSee($employee->email)
            ->assertSee('Employee')
            ->assertSee('Active');

        $this->actingAs($admin)
            ->get(route('staff.create'))
            ->assertOk()
            ->assertViewIs('staff.create');
    }

    public function test_staff_index_is_paginated_newest_first(): void
    {
        // The logged-in admin's email is always in the navigation, so assert on employee rows only.
        $oldest = User::factory()->employee()->create(['email' => 'oldest@example.com']);
        User::factory()->count(StaffService::PER_PAGE - 2)->employee()->create();
        $newest = User::factory()->employee()->create(['email' => 'newest@example.com']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('staff.index'))
            ->assertOk()
            ->assertSee($newest->email)
            ->assertDontSee($oldest->email);

        $this->actingAs($admin)
            ->get(route('staff.index', ['page' => 2]))
            ->assertOk()
            ->assertSee($oldest->email)
            ->assertDontSee($newest->email);
    }

    public function test_empty_state_is_not_shown_on_out_of_range_page(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('staff.index', ['page' => 99]))
            ->assertOk()
            ->assertDontSee('No staff members yet.');
    }

    public function test_admin_can_create_employee(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post('/staff', $this->validPayload());

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('success', 'Employee Created Successfully');

        $user = User::where('email', 'new.employee@example.com')->first();

        $this->assertNotNull($user);
        $this->assertSame('New Employee', $user->name);
        $this->assertSame(UserRole::Employee, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('secret-password', $user->password));
    }

    public function test_create_ignores_role_and_active_status_input(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post('/staff', $this->validPayload(['role' => 'admin', 'is_active' => '0']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('staff.index'));

        $user = User::where('email', 'new.employee@example.com')->first();

        $this->assertNotNull($user);
        $this->assertSame(UserRole::Employee, $user->role);
        $this->assertTrue($user->is_active);
    }

    #[DataProvider('invalidStaffPayloads')]
    public function test_create_validates_input(array $overrides, string $errorField): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create(['email' => 'taken@example.com']);
        $usersBefore = User::count();

        $response = $this->actingAs($admin)
            ->from(route('staff.create'))
            ->post('/staff', $this->validPayload($overrides));

        $response
            ->assertSessionHasErrors($errorField)
            ->assertRedirect(route('staff.create'));

        $this->assertSame($usersBefore, User::count());
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidStaffPayloads(): array
    {
        return [
            'missing name' => [['name' => ''], 'name'],
            'missing email' => [['email' => ''], 'email'],
            'missing password' => [['password' => '', 'password_confirmation' => ''], 'password'],
            'invalid email' => [['email' => 'not-an-email'], 'email'],
            'uppercase email' => [['email' => 'New.Employee@Example.com'], 'email'],
            'duplicate email' => [['email' => 'taken@example.com'], 'email'],
            'password confirmation mismatch' => [['password_confirmation' => 'different-password'], 'password'],
            'password too short' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
        ];
    }

    public function test_admin_can_deactivate_employee_who_then_can_not_log_in(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->employee()->create();

        $response = $this->actingAs($admin)->patch(route('staff.deactivate', $employee));

        $response
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('success', 'Employee Deactivated Successfully');

        $this->assertFalse($employee->fresh()->is_active);

        $this->post('/logout');
        $this->assertGuest();

        $this->post('/login', [
            'email' => $employee->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_admin_can_not_deactivate_themselves(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->patch(route('staff.deactivate', $admin))
            ->assertForbidden();

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_admin_can_not_deactivate_another_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->patch(route('staff.deactivate', $otherAdmin))
            ->assertForbidden();

        $this->assertTrue($otherAdmin->fresh()->is_active);
    }

    public function test_deactivating_unknown_user_returns_not_found(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->patch('/staff/999999/deactivate')
            ->assertNotFound();
    }

    public function test_index_shows_deactivate_button_only_for_active_employees(): void
    {
        $admin = User::factory()->admin()->create();
        $active = User::factory()->employee()->create();
        $inactive = User::factory()->employee()->inactive()->create();

        $this->actingAs($admin)
            ->get(route('staff.index'))
            ->assertOk()
            ->assertSee(route('staff.deactivate', $active))
            ->assertDontSee(route('staff.deactivate', $inactive))
            ->assertDontSee(route('staff.deactivate', $admin));
    }

    public function test_staff_link_is_shown_only_to_admins(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->employee()->create();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('staff.index'));

        $this->actingAs($employee)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('staff.index'));
    }

    public function test_success_message_is_rendered_after_redirect(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->followingRedirects()
            ->post('/staff', $this->validPayload())
            ->assertOk()
            ->assertSee('role="status"', false)
            ->assertSee('Employee Created Successfully');
    }
}
