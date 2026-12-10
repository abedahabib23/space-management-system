<?php

namespace Tests\Feature\Livewire;

use App\Enums\SubscriptionStatus;
use App\Livewire\SubscriptionForm;
use App\Models\Plan;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Adding a subscription from the modal on the subscriber page. Now is 2026-12-09 10:00 in Asia/Jerusalem.
 */
class SubscriptionFormTest extends TestCase
{
    use RefreshDatabase;

    private const D06_ERROR = 'This subscriber already has a current subscription (awaiting payment, scheduled, active or frozen).';

    private const ONLY_HOURLY_NOTE = 'This subscriber already has a current subscription, so only hourly plans can be added now.';

    private const TRIGGER = "\$dispatch('open-subscription-form')";

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    private function openFor(Subscriber $subscriber, ?User $user = null): Testable
    {
        $this->actingAs($user ?? User::factory()->employee()->create());

        return Livewire::test(SubscriptionForm::class, ['subscriberId' => $subscriber->id])
            ->dispatch('open-subscription-form')
            ->assertSet('showModal', true);
    }

    private function hourlyAt(Subscriber $subscriber, string $from, int $hours): Subscription
    {
        $startsAt = Carbon::parse('2026-12-09 '.$from);

        return Subscription::factory()->for($subscriber)->hourly()->scheduled()->create([
            'starts_on' => '2026-12-09',
            'ends_on' => '2026-12-09',
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHours($hours),
            'duration_hours_snapshot' => $hours,
            'price_snapshot' => '0.00',
        ]);
    }

    public function test_staff_add_a_day_plan_subscription_from_the_modal(): void
    {
        $employee = User::factory()->employee()->create();
        $subscriber = Subscriber::factory()->create();
        $plan = Plan::factory()->create(['name' => 'Gold Desk', 'price' => '120.50', 'duration_days' => 30, 'max_freeze_days' => 5]);

        $this->openFor($subscriber, $employee)
            ->assertSet('refusal', null)
            ->assertSet('dayPlansBlocked', false)
            ->assertSet('starts_on', '2026-12-09')
            ->assertSee('Gold Desk')
            ->assertDontSee('Start time')
            ->set('plan_id', (string) $plan->id)
            ->set('starts_on', '2026-12-15')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $subscription = $subscriber->subscriptions()->sole();
        $this->assertSame(SubscriptionStatus::PendingPayment, $subscription->status);
        $this->assertSame($plan->id, $subscription->plan_id);
        $this->assertSame('2026-12-15', $subscription->starts_on->format('Y-m-d'));
        $this->assertSame('2027-01-13', $subscription->ends_on->format('Y-m-d'));
        $this->assertSame('120.50', $subscription->price_snapshot);
        $this->assertSame(30, $subscription->duration_days_snapshot);
        $this->assertSame(5, $subscription->max_freeze_days_snapshot);
        $this->assertSame($employee->id, $subscription->created_by);
        $this->assertNull($subscription->starts_at);
        $this->assertSame('Subscription Created Successfully', session('success'));
    }

    public function test_the_form_request_rules_apply(): void
    {
        $subscriber = Subscriber::factory()->create();
        $inactive = Plan::factory()->inactive()->create();

        $this->openFor($subscriber)
            ->call('save')
            ->assertHasErrors(['plan_id' => 'required'])
            ->set('plan_id', (string) $inactive->id)
            ->set('starts_on', '2026-12-08')
            ->call('save')
            ->assertHasErrors([
                'plan_id' => 'This plan is not active.',
                'starts_on' => 'The start date must be today or later.',
            ]);

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_hourly_plan_requires_and_stores_a_start_time(): void
    {
        $subscriber = Subscriber::factory()->create();
        $plan = Plan::factory()->hourly(2)->create(['name' => 'Meeting Room', 'price' => '20.00']);

        $component = $this->openFor($subscriber)
            ->set('plan_id', (string) $plan->id)
            ->assertSee('Start time')
            ->call('save')
            ->assertHasErrors(['start_time' => 'Choose a start time for an hourly plan.']);
        $this->assertDatabaseCount('subscriptions', 0);

        $component->set('start_time', '14:00')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $subscription = $subscriber->subscriptions()->sole();
        $this->assertSame('2026-12-09 14:00', $subscription->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-09 16:00', $subscription->ends_at->format('Y-m-d H:i'));
        $this->assertSame(2, $subscription->duration_hours_snapshot);
        $this->assertSame(SubscriptionStatus::PendingPayment, $subscription->status);
    }

    public function test_hourly_refusals_show_under_the_start_time(): void
    {
        $subscriber = Subscriber::factory()->create();
        $this->hourlyAt($subscriber, '14:00', 2);
        $plan = Plan::factory()->hourly(3)->create(['price' => '0.00']);

        $this->openFor($subscriber)
            ->set('plan_id', (string) $plan->id)
            ->set('start_time', '21:01')
            ->call('save')
            ->assertHasErrors(['start_time' => 'An hourly subscription must end by midnight of its start day.'])
            ->assertSee('An hourly subscription must end by midnight of its start day.')
            ->set('start_time', '13:00')
            ->call('save')
            ->assertHasErrors(['start_time' => 'This subscriber already has an hourly subscription at this time.']);

        $this->assertSame(1, $subscriber->subscriptions()->count());
    }

    public function test_day_plan_ignores_a_start_time_left_in_the_form(): void
    {
        $subscriber = Subscriber::factory()->create();
        $plan = Plan::factory()->create(['price' => '75.00']);

        $this->openFor($subscriber)
            ->set('plan_id', (string) $plan->id)
            ->set('start_time', '14:00')
            ->call('save')
            ->assertHasNoErrors();

        $subscription = $subscriber->subscriptions()->sole();
        $this->assertNull($subscription->starts_at);
        $this->assertSame('75.00', $subscription->price_snapshot);
    }

    public function test_locked_values_cannot_be_changed_from_the_browser(): void
    {
        $subscriber = Subscriber::factory()->create();
        $other = Subscriber::factory()->create();

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->openFor($subscriber)->set('subscriberId', $other->id);
    }

    public function test_refusal_cannot_be_cleared_from_the_browser(): void
    {
        $subscriber = Subscriber::factory()->inactive()->create();

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->openFor($subscriber)->set('refusal', null);
    }

    public function test_current_day_subscription_without_an_hourly_plan_shows_the_d06_refusal(): void
    {
        $subscriber = Subscriber::factory()->create();
        Subscription::factory()->for($subscriber)->active()->create(['price_snapshot' => '0.00']);
        $plan = Plan::factory()->create(['name' => 'Monthly Desk']);

        $this->openFor($subscriber)
            ->assertSet('refusal', self::D06_ERROR)
            ->assertSee(self::D06_ERROR)
            ->assertDontSee('Monthly Desk')
            ->set('plan_id', (string) $plan->id)
            ->call('save')
            ->assertHasErrors(['subscription' => self::D06_ERROR]);

        $this->assertSame(1, $subscriber->subscriptions()->count());
    }

    public function test_money_owed_is_shown_as_the_refusal(): void
    {
        $subscriber = Subscriber::factory()->create();
        Subscription::factory()->for($subscriber)->expired()->create(['price_snapshot' => '50.00']);
        $plan = Plan::factory()->create();
        $owed = "The subscriber still owes \u{2066}50.00 ".config('app.currency')."\u{2069}. Record the remaining payments before adding a subscription.";

        $this->openFor($subscriber)
            ->assertSet('refusal', $owed)
            ->assertSee($owed)
            ->set('plan_id', (string) $plan->id)
            ->call('save')
            ->assertHasErrors(['subscription' => $owed]);

        $this->assertSame(1, $subscriber->subscriptions()->count());
    }

    public function test_inactive_subscriber_is_refused(): void
    {
        $subscriber = Subscriber::factory()->inactive()->create();
        $plan = Plan::factory()->create();

        $this->openFor($subscriber)
            ->assertSet('refusal', 'This subscriber is inactive.')
            ->assertSee('This subscriber is inactive.')
            ->set('plan_id', (string) $plan->id)
            ->call('save')
            ->assertHasErrors(['subscription' => 'This subscriber is inactive.']);

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_current_day_subscription_leaves_only_hourly_plans(): void
    {
        $subscriber = Subscriber::factory()->create();
        Subscription::factory()->for($subscriber)->active()->create(['price_snapshot' => '0.00']);
        $dayPlan = Plan::factory()->create(['name' => 'Monthly Desk']);
        $hourly = Plan::factory()->hourly(2)->create(['name' => 'Meeting Room', 'price' => '20.00']);
        Plan::factory()->hourly()->inactive()->create(['name' => 'Old Room']);

        $component = $this->openFor($subscriber)
            ->assertSet('refusal', null)
            ->assertSet('dayPlansBlocked', true)
            ->assertSee(self::ONLY_HOURLY_NOTE)
            ->assertSee('Meeting Room')
            ->assertDontSee('Monthly Desk')
            ->assertDontSee('Old Room');

        $component->set('plan_id', (string) $dayPlan->id)
            ->set('starts_on', '2026-12-20')
            ->call('save')
            ->assertHasErrors(['subscription' => self::D06_ERROR])
            ->assertSee(self::D06_ERROR);
        $this->assertSame(1, $subscriber->subscriptions()->count());

        $component->set('plan_id', (string) $hourly->id)
            ->set('starts_on', '2026-12-09')
            ->set('start_time', '14:00')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame(1, $subscriber->subscriptions()->where('duration_unit_snapshot', 'hours')->count());
    }

    public function test_subscriber_page_opens_the_modal_instead_of_linking_to_the_old_page(): void
    {
        $this->actingAs(User::factory()->employee()->create());
        $subscriber = Subscriber::factory()->create();

        $this->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee(self::TRIGGER, false)
            ->assertDontSee('href="'.route('subscribers.subscriptions.create', $subscriber).'"', false)
            ->assertSeeLivewire(SubscriptionForm::class);
    }

    public function test_subscriber_page_hides_the_trigger_when_a_subscription_cannot_be_added(): void
    {
        $this->actingAs(User::factory()->employee()->create());
        $subscriber = Subscriber::factory()->inactive()->create();

        $this->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertDontSee(self::TRIGGER, false);
    }
}
