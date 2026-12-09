<?php

namespace Tests\Feature\Plan;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->call($method, str_replace('{id}', (string) $plan->id, $uri), $this->validPayload(['included_hours' => '10']))
            ->assertForbidden();

        $plan->refresh();

        $this->assertSame(1, Plan::count());
        $this->assertSame('Original', $plan->name);
        $this->assertSame('10.00', $plan->price);
        $this->assertSame($active, $plan->is_active);
        $this->assertNull($plan->included_hours);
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
            ->assertSee(route('plans.create'))
            ->assertSee(route('plans.edit', $active));

        $this->actingAs($admin)->get(route('plans.show', $active))
            ->assertOk()
            ->assertSee(route('plans.edit', $active))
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
            'zero included hours' => [['included_hours' => '0'], 'included_hours'],
            'negative included hours' => [['included_hours' => '-1'], 'included_hours'],
            'included hours above maximum' => [['included_hours' => '10000'], 'included_hours'],
            'fractional included hours' => [['included_hours' => '1.5'], 'included_hours'],
            'non-numeric included hours' => [['included_hours' => 'abc'], 'included_hours'],
        ];
    }

    // ---------------------------------------------------------------
    // Hours bundle (included_hours)
    // ---------------------------------------------------------------

    #[DataProvider('includedHours')]
    public function test_included_hours_is_stored_and_empty_means_unlimited(?string $input, ?int $stored): void
    {
        $this->actingAs($this->staff('admin'))
            ->post(route('plans.store'), $this->validPayload(['included_hours' => $input]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('plans.index'));

        $plan = Plan::where('name', 'Monthly Desk')->firstOrFail();

        $this->assertSame($stored, $plan->included_hours);
        $this->assertSame($stored !== null, $plan->isHourBundle());
    }

    /**
     * @return array<string, array{string|null, int|null}>
     */
    public static function includedHours(): array
    {
        return [
            'empty' => ['', null],
            'minimum' => ['1', 1],
            'maximum' => ['9999', 9999],
        ];
    }

    public function test_admin_can_add_and_remove_included_hours_on_update(): void
    {
        $admin = $this->staff('admin');
        $plan = Plan::factory()->create(['name' => 'Monthly Desk', 'included_hours' => null]);

        $this->actingAs($admin)
            ->put(route('plans.update', $plan), $this->validPayload(['included_hours' => '20']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('plans.index'));
        $this->assertSame(20, $plan->fresh()->included_hours);

        $this->actingAs($admin)
            ->put(route('plans.update', $plan), $this->validPayload(['included_hours' => '']))
            ->assertSessionHasNoErrors();
        $this->assertNull($plan->fresh()->included_hours);
    }

    public function test_plan_pages_show_included_hours_or_unlimited(): void
    {
        $employee = $this->staff('employee');
        $bundle = Plan::factory()->hourBundle(12)->create(['name' => 'Bundle Plan']);
        $dayPlan = Plan::factory()->create(['name' => 'Day Plan']);

        $this->actingAs($employee)->get(route('plans.index'))
            ->assertOk()
            ->assertSee('12 hours included');
        $this->actingAs($employee)->get(route('plans.show', $bundle))
            ->assertOk()
            ->assertSee('12 hours included')
            ->assertDontSee('Unlimited during the duration');
        $this->actingAs($employee)->get(route('plans.show', $dayPlan))
            ->assertOk()
            ->assertSee('Unlimited during the duration')
            ->assertDontSee('hours included');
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
