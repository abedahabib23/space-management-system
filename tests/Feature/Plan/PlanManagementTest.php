<?php

namespace Tests\Feature\Plan;

use App\Enums\PlanDurationUnit;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlanManagementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string|null>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Monthly Desk',
            'price' => '19.99',
            'duration_days' => '30',
            'max_freeze_days' => '7',
            'features' => "Hot desk\nWi-Fi",
        ], $overrides);
    }

    private function staff(string $role): User
    {
        return User::factory()->{$role}()->create();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function staffRoles(): array
    {
        return [
            'admin' => ['admin'],
            'employee' => ['employee'],
        ];
    }

    // ---------------------------------------------------------------
    // Guests and read access
    // ---------------------------------------------------------------

    #[DataProvider('planRoutes')]
    public function test_guest_is_redirected_to_login(string $method, string $uri): void
    {
        $plan = Plan::factory()->create(['name' => 'Original']);

        $this->call($method, str_replace('{id}', (string) $plan->id, $uri), $this->validPayload())
            ->assertRedirect(route('login'));

        $this->assertSame(1, Plan::count());
        $this->assertSame('Original', $plan->fresh()->name);
        $this->assertTrue($plan->fresh()->is_active);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function planRoutes(): array
    {
        return [
            'index' => ['GET', '/plans'],
            'create' => ['GET', '/plans/create'],
            'store' => ['POST', '/plans'],
            'show' => ['GET', '/plans/{id}'],
            'edit' => ['GET', '/plans/{id}/edit'],
            'update' => ['PUT', '/plans/{id}'],
            'activate' => ['PATCH', '/plans/{id}/activate'],
            'deactivate' => ['PATCH', '/plans/{id}/deactivate'],
        ];
    }

    #[DataProvider('staffRoles')]
    public function test_staff_can_view_plan_list_and_details(string $role): void
    {
        $user = $this->staff($role);
        $plan = Plan::factory()->create(['name' => 'Monthly Desk', 'price' => '19.99']);

        $this->actingAs($user)->get(route('plans.index'))
            ->assertOk()->assertViewIs('plans.index')->assertSee('Monthly Desk')->assertSee('19.99');
        $this->actingAs($user)->get(route('plans.show', $plan))
            ->assertOk()->assertViewIs('plans.show')->assertSee('Monthly Desk')->assertSee('19.99');
    }

    public function test_index_shows_no_freezing_when_max_freeze_days_is_zero(): void
    {
        Plan::factory()->create(['max_freeze_days' => 0]);

        $this->actingAs($this->staff('employee'))
            ->get(route('plans.index'))
            ->assertOk()
            ->assertSee('No freezing');
    }

    // ---------------------------------------------------------------
    // Authorization of write actions
    // ---------------------------------------------------------------

    #[DataProvider('writeRoutes')]
    public function test_employee_can_not_use_write_actions(string $method, string $uri, bool $active): void
    {
        $plan = Plan::factory()->create(['name' => 'Original', 'price' => '10.00', 'is_active' => $active]);

        $this->actingAs($this->staff('employee'))
            ->call($method, str_replace('{id}', (string) $plan->id, $uri), $this->validPayload())
            ->assertForbidden();

        $plan->refresh();

        $this->assertSame(1, Plan::count());
        $this->assertSame('Original', $plan->name);
        $this->assertSame('10.00', $plan->price);
        $this->assertSame($active, $plan->is_active);
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function writeRoutes(): array
    {
        return [
            'create' => ['GET', '/plans/create', true],
            'store' => ['POST', '/plans', true],
            'edit' => ['GET', '/plans/{id}/edit', true],
            'update' => ['PUT', '/plans/{id}', true],
            'activate' => ['PATCH', '/plans/{id}/activate', false],
            'deactivate' => ['PATCH', '/plans/{id}/deactivate', true],
        ];
    }

    public function test_create_route_is_not_shadowed_by_show_route(): void
    {
        $this->actingAs($this->staff('admin'))
            ->get('/plans/create')
            ->assertOk()
            ->assertViewIs('plans.create');

        $this->actingAs($this->staff('employee'))
            ->get('/plans/create')
            ->assertForbidden();
    }

    public function test_admin_sees_write_controls(): void
    {
        $admin = $this->staff('admin');
        $active = Plan::factory()->create();
        $inactive = Plan::factory()->inactive()->create();

        $this->actingAs($admin)->get(route('plans.index'))
            ->assertOk()
            ->assertSee("\$dispatch('open-plan-form')", false)
            ->assertSee("\$dispatch('open-plan-form', { id: {$active->id} })", false);

        $this->actingAs($admin)->get(route('plans.show', $active))
            ->assertOk()
            ->assertSee("\$dispatch('open-plan-form', { id: {$active->id} })", false)
            ->assertSee(route('plans.deactivate', $active))
            ->assertDontSee(route('plans.activate', $active));

        $this->actingAs($admin)->get(route('plans.show', $inactive))
            ->assertOk()
            ->assertSee(route('plans.activate', $inactive))
            ->assertDontSee(route('plans.deactivate', $inactive));
    }

    public function test_employee_sees_no_write_controls(): void
    {
        $employee = $this->staff('employee');
        $active = Plan::factory()->create();
        $inactive = Plan::factory()->inactive()->create();

        $this->actingAs($employee)->get(route('plans.index'))
            ->assertOk()
            ->assertDontSee(route('plans.create'))
            ->assertDontSee(route('plans.edit', $active))
            ->assertDontSee(route('plans.edit', $inactive));

        foreach ([$active, $inactive] as $plan) {
            $this->actingAs($employee)->get(route('plans.show', $plan))
                ->assertOk()
                ->assertDontSee(route('plans.edit', $plan))
                ->assertDontSee(route('plans.activate', $plan))
                ->assertDontSee(route('plans.deactivate', $plan));
        }
    }

    // ---------------------------------------------------------------
    // Create
    // ---------------------------------------------------------------

    public function test_admin_can_create_plan_and_it_starts_active(): void
    {
        $this->actingAs($this->staff('admin'))
            ->post(route('plans.store'), $this->validPayload(['is_active' => '0']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('plans.index'))
            ->assertSessionHas('success', 'Plan Created Successfully');

        $plan = Plan::where('name', 'Monthly Desk')->firstOrFail();

        $this->assertSame('19.99', $plan->price);
        $this->assertSame(30, $plan->duration_days);
        $this->assertSame(7, $plan->max_freeze_days);
        $this->assertSame("Hot desk\nWi-Fi", $plan->features);
        $this->assertTrue($plan->is_active);
    }

    #[DataProvider('exactPrices')]
    public function test_price_is_stored_exactly(string $input, string $stored): void
    {
        $this->actingAs($this->staff('admin'))
            ->post(route('plans.store'), $this->validPayload(['price' => $input]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('plans.index'));

        $this->assertSame($stored, Plan::where('name', 'Monthly Desk')->firstOrFail()->price);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function exactPrices(): array
    {
        return [
            'two decimals' => ['19.99', '19.99'],
            'whole number' => ['1500', '1500.00'],
            'maximum' => ['99999999.99', '99999999.99'],
            'zero' => ['0', '0.00'],
        ];
    }

    #[DataProvider('acceptedBoundaries')]
    public function test_duration_and_freeze_boundaries_are_accepted(string $duration, string $maxFreeze): void
    {
        $this->actingAs($this->staff('admin'))
            ->post(route('plans.store'), $this->validPayload([
                'duration_days' => $duration,
                'max_freeze_days' => $maxFreeze,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('plans.index'));

        $plan = Plan::where('name', 'Monthly Desk')->firstOrFail();

        $this->assertSame((int) $duration, $plan->duration_days);
        $this->assertSame((int) $maxFreeze, $plan->max_freeze_days);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function acceptedBoundaries(): array
    {
        return [
            'minimum duration' => ['1', '0'],
            'maximum duration' => ['3650', '0'],
            'freeze equal to duration' => ['30', '30'],
            'no freezing' => ['30', '0'],
        ];
    }

    #[DataProvider('invalidPlanPayloads')]
    public function test_create_validates_input(array $overrides, string $errorField): void
    {
        Plan::factory()->create(['name' => 'Taken Plan']);

        $this->actingAs($this->staff('admin'))
            ->from(route('plans.create'))
            ->post(route('plans.store'), $this->validPayload($overrides))
            ->assertSessionHasErrors($errorField)
            ->assertRedirect(route('plans.create'));

        $this->assertSame(1, Plan::count());
    }

    /**
     * @return array<string, array{array<string, string|null>, string}>
     */
    public static function invalidPlanPayloads(): array
    {
        return [
            'price with three decimals' => [['price' => '19.999'], 'price'],
            'price in exponent notation' => [['price' => '1e3'], 'price'],
            'negative price' => [['price' => '-1'], 'price'],
            'price above maximum' => [['price' => '100000000'], 'price'],
            'non-numeric price' => [['price' => 'abc'], 'price'],
            'missing price' => [['price' => ''], 'price'],
            'zero duration' => [['duration_days' => '0', 'max_freeze_days' => '0'], 'duration_days'],
            'duration above maximum' => [['duration_days' => '3651'], 'duration_days'],
            'fractional duration' => [['duration_days' => '1.5', 'max_freeze_days' => '0'], 'duration_days'],
            'missing duration' => [['duration_days' => ''], 'duration_days'],
            'negative max freeze' => [['max_freeze_days' => '-1'], 'max_freeze_days'],
            'max freeze above duration' => [['duration_days' => '30', 'max_freeze_days' => '31'], 'max_freeze_days'],
            'missing max freeze' => [['max_freeze_days' => ''], 'max_freeze_days'],
            'missing name' => [['name' => ''], 'name'],
            'name longer than 255 characters' => [['name' => str_repeat('a', 256)], 'name'],
            'duplicate name' => [['name' => 'Taken Plan'], 'name'],
            'features longer than 2000 characters' => [['features' => str_repeat('a', 2001)], 'features'],
            'unknown duration unit' => [['duration_unit' => 'weeks'], 'duration_unit'],
        ];
    }

    // ---------------------------------------------------------------
    // Hourly plans (D-33) and the unit lock (D-37)
    // ---------------------------------------------------------------

    private const UNIT_LOCKED = "This plan already has subscriptions, so its duration unit can't be changed.";

    /**
     * An hourly plan payload that still carries day-based values, which must be ignored.
     *
     * @return array<string, string|null>
     */
    private function hourlyPayload(array $overrides = []): array
    {
        return $this->validPayload(array_merge(['duration_unit' => 'hours', 'duration_hours' => '3'], $overrides));
    }

    /**
     * @return array<string, string|null>
     */
    private function payloadFor(string $unit, array $overrides = []): array
    {
        return $unit === 'hours'
            ? $this->hourlyPayload($overrides)
            : $this->validPayload(array_merge(['duration_unit' => 'days'], $overrides));
    }

    public function test_admin_creates_an_hourly_plan_lasting_one_day_without_freezing(): void
    {
        $this->actingAs($this->staff('admin'))
            ->post(route('plans.store'), $this->hourlyPayload(['duration_days' => '3650', 'max_freeze_days' => '30']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('plans.index'));

        $plan = Plan::where('name', 'Monthly Desk')->firstOrFail();

        $this->assertSame(PlanDurationUnit::Hours, $plan->duration_unit);
        $this->assertSame(3, $plan->duration_hours);
        $this->assertSame(1, $plan->duration_days);
        $this->assertSame(0, $plan->max_freeze_days);
        $this->assertTrue($plan->is_active);
    }

    #[DataProvider('acceptedHours')]
    public function test_hourly_plan_accepts_one_to_twelve_hours_without_day_fields(string $hours): void
    {
        $this->actingAs($this->staff('admin'))
            ->post(route('plans.store'), $this->hourlyPayload(['duration_hours' => $hours, 'duration_days' => '', 'max_freeze_days' => '']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('plans.index'));

        $this->assertSame((int) $hours, Plan::where('name', 'Monthly Desk')->firstOrFail()->duration_hours);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function acceptedHours(): array
    {
        return [
            'minimum' => ['1'],
            'maximum' => ['12'],
        ];
    }

    #[DataProvider('invalidHours')]
    public function test_hourly_plan_refuses_hours_outside_one_to_twelve(string $hours): void
    {
        $this->actingAs($this->staff('admin'))
            ->from(route('plans.create'))
            ->post(route('plans.store'), $this->hourlyPayload(['duration_hours' => $hours]))
            ->assertSessionHasErrors('duration_hours')
            ->assertRedirect(route('plans.create'));

        $this->assertSame(0, Plan::count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidHours(): array
    {
        return [
            'zero' => ['0'],
            'above maximum' => ['13'],
            'fractional' => ['1.5'],
            'missing' => [''],
        ];
    }

    public function test_plan_without_a_unit_is_day_based_and_ignores_posted_hours(): void
    {
        $this->actingAs($this->staff('admin'))
            ->post(route('plans.store'), $this->validPayload(['duration_hours' => '5']))
            ->assertSessionHasNoErrors();

        $plan = Plan::where('name', 'Monthly Desk')->firstOrFail();

        $this->assertSame(PlanDurationUnit::Days, $plan->duration_unit);
        $this->assertNull($plan->duration_hours);
        $this->assertSame(30, $plan->duration_days);
        $this->assertSame(7, $plan->max_freeze_days);
    }

    public function test_plan_without_subscriptions_can_switch_unit_both_ways(): void
    {
        $admin = $this->staff('admin');
        $plan = Plan::factory()->create(['name' => 'Monthly Desk', 'duration_days' => 30, 'max_freeze_days' => 7]);

        $this->actingAs($admin)
            ->put(route('plans.update', $plan), $this->hourlyPayload(['duration_hours' => '4']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('plans.index'));

        $plan->refresh();
        $this->assertSame(PlanDurationUnit::Hours, $plan->duration_unit);
        $this->assertSame(4, $plan->duration_hours);
        $this->assertSame(1, $plan->duration_days);
        $this->assertSame(0, $plan->max_freeze_days);

        $this->actingAs($admin)
            ->put(route('plans.update', $plan), $this->payloadFor('days', ['duration_days' => '90', 'max_freeze_days' => '10']))
            ->assertSessionHasNoErrors();

        $plan->refresh();
        $this->assertSame(PlanDurationUnit::Days, $plan->duration_unit);
        $this->assertNull($plan->duration_hours);
        $this->assertSame(90, $plan->duration_days);
        $this->assertSame(10, $plan->max_freeze_days);
    }

    public function test_update_without_a_unit_keeps_the_plans_current_unit(): void
    {
        $plan = Plan::factory()->hourly(2)->create(['name' => 'Monthly Desk']);

        $this->actingAs($this->staff('admin'))
            ->put(route('plans.update', $plan), $this->validPayload(['duration_hours' => '5']))
            ->assertSessionHasNoErrors();

        $plan->refresh();
        $this->assertSame(PlanDurationUnit::Hours, $plan->duration_unit);
        $this->assertSame(5, $plan->duration_hours);
        $this->assertSame(1, $plan->duration_days);
        $this->assertSame(0, $plan->max_freeze_days);
    }

    #[DataProvider('lockedUnits')]
    public function test_unit_of_a_plan_with_subscriptions_cannot_change_but_its_other_terms_can(string $unit, string $otherUnit): void
    {
        $admin = $this->staff('admin');
        $factory = Plan::factory();
        $plan = ($unit === 'hours' ? $factory->hourly(2) : $factory)->create(['name' => 'Monthly Desk', 'price' => '10.00']);
        Subscription::factory()->for($plan)->cancelled()->create();

        $this->actingAs($admin)
            ->from(route('plans.edit', $plan))
            ->put(route('plans.update', $plan), $this->payloadFor($otherUnit, ['price' => '25.00']))
            ->assertSessionHasErrors(['duration_unit' => self::UNIT_LOCKED])
            ->assertRedirect(route('plans.edit', $plan));

        $this->assertSame($unit, $plan->fresh()->duration_unit->value);
        $this->assertSame('10.00', $plan->fresh()->price);

        $this->actingAs($admin)
            ->put(route('plans.update', $plan), $this->payloadFor($unit, ['price' => '25.00']))
            ->assertSessionHasNoErrors();

        $this->assertSame($unit, $plan->fresh()->duration_unit->value);
        $this->assertSame('25.00', $plan->fresh()->price);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function lockedUnits(): array
    {
        return [
            'day plan to hours' => ['days', 'hours'],
            'hourly plan to days' => ['hours', 'days'],
        ];
    }

    public function test_edit_page_locks_the_unit_only_when_the_plan_has_subscriptions(): void
    {
        $admin = $this->staff('admin');
        $used = Plan::factory()->create();
        $unused = Plan::factory()->create();
        Subscription::factory()->for($used)->create();
        $disabledRadio = '#<input type="radio" name="duration_unit"[^>]*\sdisabled[\s>]#';

        $locked = $this->actingAs($admin)->get(route('plans.edit', $used))->assertOk()->assertSee(self::UNIT_LOCKED);
        $this->assertSame(2, preg_match_all($disabledRadio, $locked->getContent()));

        $open = $this->actingAs($admin)->get(route('plans.edit', $unused))->assertOk()->assertDontSee(self::UNIT_LOCKED);
        $this->assertSame(0, preg_match_all($disabledRadio, $open->getContent()));
    }

    public function test_plan_pages_show_the_duration_in_hours_or_days(): void
    {
        $employee = $this->staff('employee');
        $hourly = Plan::factory()->hourly(3)->create();
        $daily = Plan::factory()->create(['duration_days' => 30]);

        $this->actingAs($employee)->get(route('plans.index'))->assertOk()->assertSeeText('3 hours')->assertSeeText('30 days');
        $this->actingAs($employee)->get(route('plans.show', $hourly))->assertOk()->assertSeeText('3 hours')->assertDontSeeText('30 days');
        $this->actingAs($employee)->get(route('plans.show', $daily))->assertOk()->assertSeeText('30 days')->assertDontSeeText('3 hours');
    }

    // ---------------------------------------------------------------
    // Update
    // ---------------------------------------------------------------

    public function test_admin_can_update_plan(): void
    {
        $plan = Plan::factory()->create(['name' => 'Old Name', 'price' => '10.00', 'duration_days' => 30, 'max_freeze_days' => 0]);

        $this->actingAs($this->staff('admin'))
            ->put(route('plans.update', $plan), $this->validPayload([
                'name' => 'Quarterly Desk',
                'price' => '55.50',
                'duration_days' => '90',
                'max_freeze_days' => '14',
                'features' => null,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('plans.index'))
            ->assertSessionHas('success', 'Plan Updated Successfully');

        $plan->refresh();

        $this->assertSame('Quarterly Desk', $plan->name);
        $this->assertSame('55.50', $plan->price);
        $this->assertSame(90, $plan->duration_days);
        $this->assertSame(14, $plan->max_freeze_days);
        $this->assertNull($plan->features);
    }

    public function test_update_accepts_own_name(): void
    {
        $plan = Plan::factory()->create(['name' => 'Monthly Desk', 'price' => '10.00']);

        $this->actingAs($this->staff('admin'))
            ->put(route('plans.update', $plan), $this->validPayload(['price' => '12.00']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('plans.index'));

        $this->assertSame('12.00', $plan->fresh()->price);
    }

    public function test_name_is_unique_regardless_of_case(): void
    {
        Plan::factory()->create(['name' => 'Monthly Desk']);

        $this->actingAs($this->staff('admin'))
            ->from(route('plans.create'))
            ->post(route('plans.store'), $this->validPayload(['name' => 'monthly DESK']))
            ->assertSessionHasErrors('name')
            ->assertRedirect(route('plans.create'));

        $this->assertSame(1, Plan::count());
    }

    public function test_update_accepts_own_name_in_other_case(): void
    {
        $plan = Plan::factory()->create(['name' => 'Monthly Desk']);

        $this->actingAs($this->staff('admin'))
            ->put(route('plans.update', $plan), $this->validPayload(['name' => 'MONTHLY desk']))
            ->assertSessionHasNoErrors();

        $this->assertSame('MONTHLY desk', $plan->fresh()->name);
    }

    public function test_prices_are_shown_with_the_currency(): void
    {
        $plan = Plan::factory()->create(['price' => '45.00']);
        $employee = $this->staff('employee');

        $this->actingAs($employee)->get(route('plans.index'))->assertOk()->assertSeeText('45.00 ILS');
        $this->actingAs($employee)->get(route('plans.show', $plan))->assertOk()->assertSeeText('45.00 ILS');
    }

    public function test_update_refuses_another_plans_name(): void
    {
        Plan::factory()->create(['name' => 'Taken Plan']);
        $plan = Plan::factory()->create(['name' => 'Monthly Desk']);

        $this->actingAs($this->staff('admin'))
            ->from(route('plans.edit', $plan))
            ->put(route('plans.update', $plan), $this->validPayload(['name' => 'Taken Plan']))
            ->assertSessionHasErrors('name')
            ->assertRedirect(route('plans.edit', $plan));

        $this->assertSame('Monthly Desk', $plan->fresh()->name);
    }

    public function test_update_refuses_duration_below_max_freeze_days(): void
    {
        $plan = Plan::factory()->create(['name' => 'Monthly Desk', 'duration_days' => 30, 'max_freeze_days' => 10]);

        $this->actingAs($this->staff('admin'))
            ->from(route('plans.edit', $plan))
            ->put(route('plans.update', $plan), $this->validPayload(['duration_days' => '5', 'max_freeze_days' => '10']))
            ->assertSessionHasErrors('max_freeze_days')
            ->assertRedirect(route('plans.edit', $plan));

        $plan->refresh();

        $this->assertSame(30, $plan->duration_days);
        $this->assertSame(10, $plan->max_freeze_days);
    }

    public function test_update_ignores_active_status_input(): void
    {
        $plan = Plan::factory()->inactive()->create(['name' => 'Monthly Desk']);

        $this->actingAs($this->staff('admin'))
            ->put(route('plans.update', $plan), $this->validPayload(['is_active' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertFalse($plan->fresh()->is_active);
    }

    // ---------------------------------------------------------------
    // Activate / deactivate
    // ---------------------------------------------------------------

    public function test_admin_can_deactivate_and_activate_plan(): void
    {
        $admin = $this->staff('admin');
        $plan = Plan::factory()->create();

        $this->actingAs($admin)
            ->patch(route('plans.deactivate', $plan))
            ->assertRedirect(route('plans.show', $plan))
            ->assertSessionHas('success', 'Plan Deactivated Successfully');
        $this->assertFalse($plan->fresh()->is_active);

        $this->actingAs($admin)
            ->patch(route('plans.activate', $plan))
            ->assertRedirect(route('plans.show', $plan))
            ->assertSessionHas('success', 'Plan Activated Successfully');
        $this->assertTrue($plan->fresh()->is_active);
    }

    // ---------------------------------------------------------------
    // Delete / restore (D-38, D-39). Employees' 403 on these routes is covered by AC-15.
    // ---------------------------------------------------------------

    public function test_admin_sees_the_delete_button_with_a_confirm_dialog(): void
    {
        $plan = Plan::factory()->create();
        $form = 'action="'.route('plans.destroy', $plan).'" data-confirm="';

        $this->actingAs($this->staff('admin'))
            ->get(route('plans.show', $plan))
            ->assertOk()
            ->assertSee($form, false);

        $this->actingAs($this->staff('employee'))
            ->get(route('plans.show', $plan))
            ->assertOk()
            ->assertDontSee($form, false);
    }

    public function test_admin_deletes_a_plan_with_subscriptions_which_keep_showing_its_name(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
        $admin = $this->staff('admin');
        $plan = Plan::factory()->create(['name' => 'Retired Desk Plan']);
        $other = Plan::factory()->create(['name' => 'Live Plan']);
        $subscriber = Subscriber::factory()->create();
        $subscription = Subscription::factory()->for($subscriber)->for($plan)->expired()->create(['price_snapshot' => '40.00']);
        Payment::factory()->for($subscription)->create(['amount' => '40.00']);

        $this->actingAs($admin)
            ->delete(route('plans.destroy', $plan))
            ->assertRedirect(route('plans.index'))
            ->assertSessionHas('success', 'Plan Deleted Successfully');

        $this->assertSoftDeleted($plan);
        $this->assertSame($admin->id, Plan::withTrashed()->find($plan->id)->deleted_by);
        $this->assertNotSoftDeleted($subscription);

        $this->actingAs($admin)->get(route('plans.index'))
            ->assertOk()
            ->assertViewHas('plans', fn ($page): bool => collect($page->items())->pluck('id')->all() === [$other->id]);
        $this->actingAs($admin)->get(route('plans.show', $plan))->assertNotFound();

        // The subscriber page (subscriptions and payment history), the expired tab and the dashboard still name it.
        $this->actingAs($admin)->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee('Retired Desk Plan');
        $this->actingAs($admin)->get(route('subscriptions.index', ['view' => 'expired']))
            ->assertOk()
            ->assertSee('Retired Desk Plan');
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
    }

    public function test_a_deleted_plan_cannot_be_chosen_for_a_new_subscription(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
        $admin = $this->staff('admin');
        $deleted = Plan::factory()->trashed()->create();
        $live = Plan::factory()->create();
        $subscriber = Subscriber::factory()->create();

        $this->actingAs($admin)->get(route('subscribers.subscriptions.create', $subscriber))
            ->assertOk()
            ->assertViewHas('plans', fn ($plans): bool => $plans->pluck('id')->all() === [$live->id]);

        $this->actingAs($admin)
            ->post(route('subscribers.subscriptions.store', $subscriber), ['plan_id' => $deleted->id, 'starts_on' => '2026-12-09'])
            ->assertSessionHasErrors(['plan_id' => 'This plan is not active.']);

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_a_subscription_on_a_deleted_plan_cannot_be_renewed(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
        $admin = $this->staff('admin');
        $plan = Plan::factory()->create();
        $subscription = Subscription::factory()->for($plan)->expired()->create(['price_snapshot' => '0.00']);
        $message = 'This plan is no longer active. Add a new subscription on an active plan once this one ends.';

        $this->actingAs($admin)->delete(route('plans.destroy', $plan))->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->post(route('subscriptions.renew', $subscription))
            ->assertSessionHasErrors(['renewal' => $message], null, 'renew-'.$subscription->id);

        $this->assertDatabaseCount('subscriptions', 1);

        $this->actingAs($admin)->get(route('subscribers.show', $subscription->subscriber_id))
            ->assertOk()
            ->assertSee($message);
    }

    public function test_admin_lists_deleted_plans_and_restores_one(): void
    {
        $admin = $this->staff('admin');
        $plan = Plan::factory()->create(['name' => 'Old Plan']);
        $live = Plan::factory()->create(['name' => 'Live Plan']);

        $this->actingAs($admin)->delete(route('plans.destroy', $plan))->assertSessionHasNoErrors();

        $this->actingAs($admin)->get(route('plans.index', ['status' => 'deleted']))
            ->assertOk()
            ->assertViewHas('plans', fn ($page): bool => collect($page->items())->pluck('id')->all() === [$plan->id])
            ->assertSee('action="'.route('plans.restore', $plan).'" data-confirm="', false)
            ->assertDontSee('Live Plan');

        $this->actingAs($admin)
            ->patch(route('plans.restore', $plan))
            ->assertRedirect(route('plans.show', $plan))
            ->assertSessionHas('success', 'Plan Restored Successfully');

        $this->assertNotSoftDeleted($plan);
        $this->assertNull($plan->fresh()->deleted_by);

        $this->actingAs($admin)->get(route('plans.index'))
            ->assertViewHas('plans', fn ($page): bool => collect($page->items())->pluck('id')->sort()->values()->all() === [$plan->id, $live->id]);
    }

    public function test_restoring_a_plan_that_is_not_deleted_returns_not_found(): void
    {
        $plan = Plan::factory()->create();

        $this->actingAs($this->staff('admin'))
            ->patch(route('plans.restore', $plan))
            ->assertNotFound();
    }

    public function test_deleted_filter_is_for_admins_only_by_query_or_json_body(): void
    {
        $employee = $this->staff('employee');
        Plan::factory()->trashed()->create();

        $this->actingAs($this->staff('admin'))->get(route('plans.index'))
            ->assertOk()
            ->assertSee('<option value="deleted"', false);

        $this->actingAs($employee)->get(route('plans.index'))
            ->assertOk()
            ->assertDontSee('<option value="deleted"', false);

        $this->actingAs($employee)->get(route('plans.index', ['status' => 'deleted']))->assertForbidden();
        $this->actingAs($employee)->json('GET', route('plans.index'), ['status' => 'deleted'])->assertForbidden();
    }

    public function test_a_deleted_plans_name_in_another_case_asks_for_a_restore(): void
    {
        $admin = $this->staff('admin');
        $deleted = Plan::factory()->trashed()->create(['name' => 'Night Owl']);
        $live = Plan::factory()->create(['name' => 'Early Bird']);
        $message = 'A deleted plan already has this name. Restore it instead.';

        $this->actingAs($admin)
            ->post(route('plans.store'), $this->validPayload(['name' => 'NIGHT owl']))
            ->assertSessionHasErrors(['name' => $message]);

        $this->actingAs($admin)
            ->put(route('plans.update', $live), $this->validPayload(['name' => 'night owl']))
            ->assertSessionHasErrors(['name' => $message]);

        $this->assertSame(1, Plan::withTrashed()->whereRaw('lower(name) = ?', ['night owl'])->count());
        $this->assertSame('Early Bird', $live->fresh()->name);
        $this->assertSoftDeleted($deleted);
    }

    // ---------------------------------------------------------------
    // Unknown records, page content, navigation
    // ---------------------------------------------------------------

    #[DataProvider('unknownPlanRoutes')]
    public function test_unknown_plan_returns_not_found(string $method, string $uri): void
    {
        $this->actingAs($this->staff('admin'))
            ->call($method, $uri, $this->validPayload())
            ->assertNotFound();

        $this->assertSame(0, Plan::count());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unknownPlanRoutes(): array
    {
        return [
            'show' => ['GET', '/plans/999999'],
            'edit' => ['GET', '/plans/999999/edit'],
            'update' => ['PUT', '/plans/999999'],
            'activate' => ['PATCH', '/plans/999999/activate'],
            'deactivate' => ['PATCH', '/plans/999999/deactivate'],
            'non-numeric show' => ['GET', '/plans/abc'],
            'non-numeric edit' => ['GET', '/plans/abc/edit'],
            'non-numeric deactivate' => ['PATCH', '/plans/abc/deactivate'],
        ];
    }

    public function test_features_are_escaped_and_listed_one_per_line(): void
    {
        $plan = Plan::factory()->create(['features' => "<script>x</script>\n\n  Second line  "]);

        $this->actingAs($this->staff('employee'))
            ->get(route('plans.show', $plan))
            ->assertOk()
            ->assertDontSee('<script>x</script>', false)
            ->assertSeeInOrder(['<span>&lt;script&gt;x&lt;/script&gt;</span>', '<span>Second line</span>'], false);
    }

    public function test_index_previews_the_first_three_features_escaped(): void
    {
        Plan::factory()->create(['features' => "<b>Desk</b>\nCoffee\nLockers\nParking"]);

        $this->actingAs($this->staff('employee'))
            ->get(route('plans.index'))
            ->assertOk()
            ->assertDontSee('<b>Desk</b>', false)
            ->assertSee('&lt;b&gt;Desk&lt;/b&gt;, Coffee, Lockers, …', false)
            ->assertDontSee('Parking');
    }

    public function test_plans_link_is_shown_to_employee(): void
    {
        $this->actingAs($this->staff('employee'))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('plans.index'));
    }
}
