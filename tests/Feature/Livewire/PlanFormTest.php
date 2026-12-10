<?php

namespace Tests\Feature\Livewire;

use App\Enums\PlanDurationUnit;
use App\Livewire\PlanForm;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class PlanFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_adds_a_day_plan_from_the_modal(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(PlanForm::class)
            ->call('open')
            ->assertSet('showModal', true)
            ->assertSet('planId', null)
            ->assertSet('duration_unit', 'days')
            ->set('name', 'Monthly Desk')
            ->set('price', '19.99')
            ->set('duration_days', '30')
            ->set('max_freeze_days', '7')
            ->set('duration_hours', '5')
            ->set('features', "Hot desk\nWi-Fi")
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $plan = Plan::sole();
        $this->assertSame('Monthly Desk', $plan->name);
        $this->assertSame('19.99', $plan->price);
        $this->assertSame(PlanDurationUnit::Days, $plan->duration_unit);
        $this->assertSame(30, $plan->duration_days);
        $this->assertSame(7, $plan->max_freeze_days);
        $this->assertNull($plan->duration_hours);
        $this->assertSame("Hot desk\nWi-Fi", $plan->features);
        $this->assertTrue($plan->is_active);
        $this->assertSame('Plan Created Successfully', session('success'));
    }

    public function test_admin_adds_an_hourly_plan_and_the_day_fields_are_not_sent(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(PlanForm::class)
            ->call('open')
            ->set('name', 'Two Hours')
            ->set('price', '5')
            ->set('duration_unit', 'hours')
            ->set('duration_hours', '2')
            ->set('duration_days', 'not a number')
            ->set('max_freeze_days', '99')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $plan = Plan::sole();
        $this->assertSame(PlanDurationUnit::Hours, $plan->duration_unit);
        $this->assertSame(2, $plan->duration_hours);
        $this->assertSame(1, $plan->duration_days);
        $this->assertSame(0, $plan->max_freeze_days);
        $this->assertNull($plan->features);
    }

    public function test_the_same_rules_as_the_form_request_apply(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Plan::factory()->create(['name' => 'Taken Plan']);
        Plan::factory()->create(['name' => 'Gone Plan'])->delete();

        Livewire::test(PlanForm::class)
            ->call('open')
            ->call('save')
            ->assertHasErrors(['name' => 'required', 'price' => 'required', 'duration_days' => 'required']);

        Livewire::test(PlanForm::class)
            ->call('open')
            ->set('name', 'Too Long')
            ->set('price', '5')
            ->set('duration_unit', 'hours')
            ->set('duration_hours', '13')
            ->call('save')
            ->assertHasErrors(['duration_hours' => 'max']);

        Livewire::test(PlanForm::class)
            ->call('open')
            ->set('name', 'taken plan')
            ->set('price', '5')
            ->set('duration_days', '30')
            ->call('save')
            ->assertHasErrors('name');

        Livewire::test(PlanForm::class)
            ->call('open')
            ->set('name', 'GONE PLAN')
            ->set('price', '5')
            ->set('duration_days', '30')
            ->call('save')
            ->assertHasErrors('name')
            ->assertSee('A deleted plan already has this name. Restore it instead.');

        Livewire::test(PlanForm::class)
            ->call('open')
            ->set('name', 'Bad Freeze')
            ->set('price', '5')
            ->set('duration_days', '10')
            ->set('max_freeze_days', '11')
            ->call('save')
            ->assertHasErrors(['max_freeze_days' => 'lte']);

        $this->assertSame(2, Plan::withTrashed()->count());
    }

    public function test_admin_edits_a_plan_and_its_own_name_is_not_a_duplicate(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $plan = Plan::factory()->create(['name' => 'Old Name', 'price' => '10.00', 'duration_days' => 30, 'max_freeze_days' => 5]);

        Livewire::test(PlanForm::class)
            ->call('open', $plan->id)
            ->assertSet('planId', $plan->id)
            ->assertSet('unitLocked', false)
            ->assertSet('name', 'Old Name')
            ->assertSet('price', '10.00')
            ->assertSet('duration_unit', 'days')
            ->assertSet('duration_days', '30')
            ->assertSet('max_freeze_days', '5')
            ->set('price', '12.50')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $plan->refresh();
        $this->assertSame('Old Name', $plan->name);
        $this->assertSame('12.50', $plan->price);
        $this->assertSame('Plan Updated Successfully', session('success'));
    }

    public function test_an_unused_plan_can_switch_its_unit(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $plan = Plan::factory()->create(['duration_days' => 30]);

        Livewire::test(PlanForm::class)
            ->call('open', $plan->id)
            ->set('duration_unit', 'hours')
            ->set('duration_hours', '3')
            ->call('save')
            ->assertHasNoErrors();

        $plan->refresh();
        $this->assertSame(PlanDurationUnit::Hours, $plan->duration_unit);
        $this->assertSame(3, $plan->duration_hours);
        $this->assertSame(1, $plan->duration_days);
    }

    public function test_a_plan_with_subscriptions_keeps_its_unit(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $plan = Plan::factory()->create(['duration_days' => 30, 'max_freeze_days' => 0]);
        Subscription::factory()->for($plan)->create();

        Livewire::test(PlanForm::class)
            ->call('open', $plan->id)
            ->assertSet('unitLocked', true)
            ->assertSee("This plan already has subscriptions, so its duration unit can't be changed.")
            ->set('duration_unit', 'hours')
            ->set('duration_hours', '2')
            ->set('duration_days', '60')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $plan->refresh();
        $this->assertSame(PlanDurationUnit::Days, $plan->duration_unit);
        $this->assertSame(60, $plan->duration_days);
        $this->assertNull($plan->duration_hours);
    }

    public function test_the_locked_properties_cannot_be_changed_from_the_browser(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $plan = Plan::factory()->create();
        Subscription::factory()->for($plan)->create();

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(PlanForm::class)
            ->call('open', $plan->id)
            ->set('unitLocked', false);
    }

    public function test_the_edited_plan_id_cannot_be_changed_from_the_browser(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $plan = Plan::factory()->create();
        $other = Plan::factory()->create();

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(PlanForm::class)
            ->call('open', $plan->id)
            ->set('planId', $other->id);
    }

    public function test_extra_posted_fields_are_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $component = Livewire::test(PlanForm::class)
            ->call('open')
            ->set('name', 'Sneaky')
            ->set('price', '5')
            ->set('duration_days', '30');

        try {
            $component->set('is_active', false);
            $this->fail('An unknown field was accepted.');
        } catch (PublicPropertyNotFoundException) {
        }

        $component->call('save')->assertHasNoErrors();

        $this->assertTrue(Plan::sole()->is_active);
    }

    public function test_employee_is_forbidden_to_open_or_save(): void
    {
        $this->actingAs(User::factory()->employee()->create());
        $plan = Plan::factory()->create(['name' => 'Original']);

        Livewire::test(PlanForm::class)
            ->call('open')
            ->assertForbidden();

        Livewire::test(PlanForm::class)
            ->call('open', $plan->id)
            ->assertForbidden();

        Livewire::test(PlanForm::class)
            ->set('name', 'Employee Plan')
            ->set('price', '5')
            ->set('duration_days', '30')
            ->call('save')
            ->assertForbidden();

        $this->assertSame(1, Plan::count());
        $this->assertSame('Original', $plan->fresh()->name);
    }

    public function test_pages_open_the_modal_instead_of_linking_to_the_old_pages(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $plan = Plan::factory()->create();

        $this->get(route('plans.index'))
            ->assertOk()
            ->assertSee("\$dispatch('open-plan-form')", false)
            ->assertSee("\$dispatch('open-plan-form', { id: {$plan->id} })", false)
            ->assertDontSee('href="'.route('plans.create').'"', false)
            ->assertDontSee('href="'.route('plans.edit', $plan).'"', false)
            ->assertSeeLivewire(PlanForm::class);

        $this->get(route('plans.show', $plan))
            ->assertOk()
            ->assertSee("\$dispatch('open-plan-form', { id: {$plan->id} })", false)
            ->assertDontSee('href="'.route('plans.edit', $plan).'"', false)
            ->assertSeeLivewire(PlanForm::class);
    }

    public function test_the_empty_list_offers_the_modal_too(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('plans.index'))
            ->assertOk()
            ->assertSee('Add the first plan')
            ->assertDontSee('href="'.route('plans.create').'"', false);
    }

    public function test_employee_pages_have_no_plan_modal(): void
    {
        $this->actingAs(User::factory()->employee()->create());
        $plan = Plan::factory()->create();

        $this->get(route('plans.index'))
            ->assertOk()
            ->assertDontSee('open-plan-form', false)
            ->assertDontSeeLivewire(PlanForm::class);

        $this->get(route('plans.show', $plan))
            ->assertOk()
            ->assertDontSee('open-plan-form', false)
            ->assertDontSeeLivewire(PlanForm::class);
    }
}
