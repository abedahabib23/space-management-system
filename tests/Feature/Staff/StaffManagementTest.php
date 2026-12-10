<?php

namespace Tests\Feature\Staff;

use App\Enums\UserRole;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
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

    public function test_admin_reactivates_a_deactivated_employee_who_can_then_log_in(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->employee()->inactive()->create();

        $this->actingAs($admin)
            ->patch(route('staff.activate', $employee))
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('success', 'Employee Activated Successfully');

        $this->assertTrue($employee->fresh()->is_active);

        $this->post('/logout');
        $this->post('/login', ['email' => $employee->email, 'password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($employee->fresh());
    }

    public function test_admin_can_not_reactivate_themselves_or_another_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->inactive()->create();

        $this->actingAs($admin)->patch(route('staff.activate', $admin))->assertForbidden();
        $this->actingAs($admin)->patch(route('staff.activate', $otherAdmin))->assertForbidden();

        $this->assertFalse($otherAdmin->fresh()->is_active);
    }

    public function test_employee_can_not_reactivate_anyone(): void
    {
        $employee = User::factory()->employee()->create();
        $inactive = User::factory()->employee()->inactive()->create();

        $this->actingAs($employee)->patch(route('staff.activate', $inactive))->assertForbidden();

        $this->assertFalse($inactive->fresh()->is_active);
    }

    public function test_index_shows_the_activate_button_only_for_inactive_employees(): void
    {
        $admin = User::factory()->admin()->create();
        $active = User::factory()->employee()->create();
        $inactive = User::factory()->employee()->inactive()->create();

        $this->actingAs($admin)
            ->get(route('staff.index'))
            ->assertOk()
            ->assertSee(route('staff.activate', $inactive))
            ->assertDontSee(route('staff.activate', $active))
            ->assertDontSee(route('staff.activate', $admin));
    }

    public function test_reactivating_shows_in_arabic(): void
    {
        $admin = User::factory()->admin()->create();
        $inactive = User::factory()->employee()->inactive()->create();

        $this->actingAs($admin)
            ->withCookie('locale', 'ar')
            ->get(route('staff.index'))
            ->assertOk()
            ->assertSee('إعادة تفعيل هذا الموظف؟ سيتمكن من تسجيل الدخول مجددًا.');
    }

    // ---------------------------------------------------------------
    // Delete / restore (D-38). Employees' 403 on these routes is covered by AC-15.
    // ---------------------------------------------------------------

    public function test_admin_deletes_an_employee_from_a_confirmed_form(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->employee()->create();
        $oldToken = $employee->getRememberToken();

        $this->actingAs($admin)
            ->get(route('staff.index'))
            ->assertOk()
            ->assertSee('action="'.route('staff.destroy', $employee).'" data-confirm="', false)
            ->assertDontSee('action="'.route('staff.destroy', $admin).'"', false);

        $this->actingAs($admin)
            ->delete(route('staff.destroy', $employee))
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('success', 'Employee Deleted Successfully');

        $this->assertSoftDeleted($employee);
        $deleted = User::withTrashed()->find($employee->id);
        $this->assertSame($admin->id, $deleted->deleted_by);
        $this->assertNotSame($oldToken, $deleted->getRememberToken());
    }

    public function test_admin_can_not_delete_themselves_or_another_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();

        $this->actingAs($admin)->delete(route('staff.destroy', $admin))->assertForbidden();
        $this->actingAs($admin)->delete(route('staff.destroy', $otherAdmin))->assertForbidden();

        $this->assertNotSoftDeleted($admin);
        $this->assertNotSoftDeleted($otherAdmin);
    }

    public function test_deleted_employee_can_not_log_in_and_their_session_ends(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->employee()->create();

        $this->post('/login', ['email' => $employee->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($employee);

        // A fresh guard resolves the user from the session again, as the next real request would.
        // Control: before the delete, the session still signs them in.
        $this->app['auth']->forgetGuards();
        $this->get('/dashboard')->assertOk();

        app(StaffService::class)->delete($employee, $admin->id);

        $this->app['auth']->forgetGuards();
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();

        $this->post('/login', ['email' => $employee->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);
        $this->assertGuest();
    }

    public function test_an_old_remember_me_cookie_does_not_work_after_delete_or_restore(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->employee()->create();
        $guard = $this->app['auth']->guard('web');
        $cookie = [$guard->getRecallerName() => $employee->id.'|'.$employee->getRememberToken().'|'.$employee->getAuthPassword()];

        // Control: the cookie signs the employee in while they exist.
        $this->withCookies($cookie)->get('/dashboard')->assertOk();
        $this->assertAuthenticatedAs($employee);

        $this->actingAs($admin)->delete(route('staff.destroy', $employee))->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->withCookies($cookie)->get('/dashboard')->assertRedirect(route('login'));

        $this->actingAs($admin)->patch(route('staff.restore', $employee))->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->withCookies($cookie)->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_deleted_employees_name_stays_on_their_payments_and_freezes(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->employee()->create(['name' => 'Departed Clerk']);
        $subscription = Subscription::factory()->active()->create(['price_snapshot' => '10.00']);
        Payment::factory()->for($subscription)->create(['amount' => '10.00', 'recorded_by' => $employee->id]);
        SubscriptionFreeze::factory()->for($subscription)->create(['performed_by' => $employee->id]);

        $this->actingAs($admin)->delete(route('staff.destroy', $employee))->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->get(route('subscribers.show', $subscription->subscriber_id))
            ->assertOk()
            ->assertSeeInOrder(['Departed Clerk', 'Departed Clerk']);
    }

    public function test_deleted_staff_list_shows_restore_and_keeps_the_filter_across_pages(): void
    {
        $admin = User::factory()->admin()->create();
        $live = User::factory()->employee()->create(['email' => 'live@example.com']);
        $deleted = User::factory()->employee()->trashed()->create(['email' => 'gone@example.com']);
        User::factory()->count(StaffService::PER_PAGE)->employee()->trashed()->create();

        $this->actingAs($admin)
            ->get(route('staff.index', ['status' => 'deleted']))
            ->assertOk()
            ->assertViewHas('deleted', true)
            ->assertDontSee('live@example.com')
            ->assertDontSee('gone@example.com')
            ->assertSee(route('staff.index', ['status' => 'deleted', 'page' => 2]));

        $this->actingAs($admin)
            ->get(route('staff.index', ['status' => 'deleted', 'page' => 2]))
            ->assertOk()
            ->assertSee('gone@example.com')
            ->assertSee('action="'.route('staff.restore', $deleted).'" data-confirm="', false);

        $this->actingAs($admin)
            ->get(route('staff.index'))
            ->assertOk()
            ->assertSee('live@example.com')
            ->assertDontSee('gone@example.com');

        $this->actingAs($admin)->get(route('staff.index', ['status' => 'other']))->assertRedirect(route('staff.index'));
        $this->assertNotSoftDeleted($live);
    }

    public function test_admin_restores_a_deleted_employee_who_can_log_in_again(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->employee()->create();
        $this->actingAs($admin)->delete(route('staff.destroy', $employee))->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->patch(route('staff.restore', $employee))
            ->assertRedirect(route('staff.index'))
            ->assertSessionHas('success', 'Employee Restored Successfully');

        $this->assertNotSoftDeleted($employee);
        $this->assertNull($employee->fresh()->deleted_by);

        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->post('/login', ['email' => $employee->email, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($employee);
    }

    public function test_restoring_a_user_who_is_not_deleted_returns_not_found(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->employee()->create();

        $this->actingAs($admin)->patch(route('staff.restore', $employee))->assertNotFound();
    }

    public function test_a_deleted_staff_members_email_asks_for_a_restore(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->employee()->trashed()->create(['email' => 'gone@example.com']);

        $this->actingAs($admin)
            ->post(route('staff.store'), $this->validPayload(['email' => 'gone@example.com']))
            ->assertSessionHasErrors(['email' => 'A deleted staff member already has this email. Restore them instead.']);

        $this->actingAs($admin)
            ->post(route('staff.store'), $this->validPayload(['email' => $admin->email]))
            ->assertSessionHasErrors(['email' => 'The email has already been taken.']);

        $this->assertSame(1, User::withTrashed()->where('email', 'gone@example.com')->count());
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
