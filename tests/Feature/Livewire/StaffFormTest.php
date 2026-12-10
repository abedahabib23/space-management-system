<?php

namespace Tests\Feature\Livewire;

use App\Enums\UserRole;
use App\Livewire\StaffForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Livewire;
use Tests\TestCase;

class StaffFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_adds_an_employee_from_the_modal(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(StaffForm::class)
            ->call('open')
            ->assertSet('showModal', true)
            ->set('name', 'Lina Saleh')
            ->set('email', 'lina@example.com')
            ->set('password', 'Secret-pass-123')
            ->set('password_confirmation', 'Secret-pass-123')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $employee = User::where('email', 'lina@example.com')->sole();
        $this->assertSame('Lina Saleh', $employee->name);
        $this->assertSame(UserRole::Employee, $employee->role);
        $this->assertTrue($employee->is_active);
        $this->assertTrue(Hash::check('Secret-pass-123', $employee->password));
        $this->assertSame('Employee Created Successfully', session('success'));
    }

    public function test_the_same_rules_as_the_form_request_apply(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        User::factory()->employee()->create(['email' => 'taken@example.com']);
        User::factory()->employee()->create(['email' => 'gone@example.com'])->delete();

        Livewire::test(StaffForm::class)
            ->call('open')
            ->call('save')
            ->assertHasErrors(['name' => 'required', 'email' => 'required', 'password' => 'required']);

        Livewire::test(StaffForm::class)
            ->call('open')
            ->set('name', 'Mismatch')
            ->set('email', 'mismatch@example.com')
            ->set('password', 'Secret-pass-123')
            ->set('password_confirmation', 'Other-pass-456')
            ->call('save')
            ->assertHasErrors(['password' => 'confirmed'])
            ->assertSet('password', '')
            ->assertSet('password_confirmation', '');

        Livewire::test(StaffForm::class)
            ->call('open')
            ->set('name', 'Taken')
            ->set('email', 'taken@example.com')
            ->set('password', 'Secret-pass-123')
            ->set('password_confirmation', 'Secret-pass-123')
            ->call('save')
            ->assertHasErrors(['email' => 'unique']);

        Livewire::test(StaffForm::class)
            ->call('open')
            ->set('name', 'Gone')
            ->set('email', 'gone@example.com')
            ->set('password', 'Secret-pass-123')
            ->set('password_confirmation', 'Secret-pass-123')
            ->call('save')
            ->assertHasErrors('email')
            ->assertSee('A deleted staff member already has this email. Restore them instead.');

        $this->assertSame(3, User::withTrashed()->count());
    }

    public function test_extra_posted_fields_are_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $component = Livewire::test(StaffForm::class)
            ->call('open')
            ->set('name', 'Sneaky')
            ->set('email', 'sneaky@example.com')
            ->set('password', 'Secret-pass-123')
            ->set('password_confirmation', 'Secret-pass-123');

        try {
            $component->set('role', 'admin');
            $this->fail('An unknown field was accepted.');
        } catch (PublicPropertyNotFoundException) {
        }

        $component->call('save')->assertHasNoErrors();

        $this->assertSame(UserRole::Employee, User::where('email', 'sneaky@example.com')->sole()->role);
    }

    public function test_employee_is_forbidden_to_open_or_save(): void
    {
        $this->actingAs(User::factory()->employee()->create());

        Livewire::test(StaffForm::class)
            ->call('open')
            ->assertForbidden();

        Livewire::test(StaffForm::class)
            ->set('name', 'Self Made')
            ->set('email', 'self@example.com')
            ->set('password', 'Secret-pass-123')
            ->set('password_confirmation', 'Secret-pass-123')
            ->call('save')
            ->assertForbidden();

        $this->assertSame(0, User::where('email', 'self@example.com')->count());
    }

    public function test_the_staff_page_opens_the_modal_instead_of_linking_to_the_old_page(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        User::factory()->employee()->create();

        $this->get(route('staff.index'))
            ->assertOk()
            ->assertSee("\$dispatch('open-staff-form')", false)
            ->assertDontSee('href="'.route('staff.create').'"', false)
            ->assertSeeLivewire(StaffForm::class);
    }
}
