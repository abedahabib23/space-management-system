<?php

namespace Tests\Feature\Subscription;

use App\Enums\FreezeStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CancelSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    private function subscriptionIn(string $state): Subscription
    {
        $factory = Subscription::factory();

        return ($state === 'pendingPayment' ? $factory : $factory->{$state}())->create();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function cancellableStates(): array
    {
        return [
            'pending payment' => ['pendingPayment'],
            'scheduled' => ['scheduled'],
            'active' => ['active'],
            'frozen' => ['frozen'],
        ];
    }

    /**
     * @return array<string, array{string, SubscriptionStatus}>
     */
    public static function finishedStates(): array
    {
        return [
            'expired' => ['expired', SubscriptionStatus::Expired],
            'cancelled' => ['cancelled', SubscriptionStatus::Cancelled],
        ];
    }

    #[DataProvider('cancellableStates')]
    public function test_admin_cancels_a_current_subscription(string $state): void
    {
        $subscription = $this->subscriptionIn($state);

        $this->actingAs(User::factory()->admin()->create())
            ->patch(route('subscriptions.cancel', $subscription))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHas('success');

        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->fresh()->status);
    }

    #[DataProvider('finishedStates')]
    public function test_finished_subscription_cannot_be_cancelled(string $state, SubscriptionStatus $status): void
    {
        $subscription = $this->subscriptionIn($state);
        $page = route('subscribers.show', $subscription->subscriber_id);

        $this->actingAs(User::factory()->admin()->create())
            ->from($page)
            ->patch(route('subscriptions.cancel', $subscription))
            ->assertRedirect($page)
            ->assertSessionHasErrors(['subscription' => 'This subscription can no longer be cancelled.']);

        $this->assertSame($status, $subscription->fresh()->status);
    }

    public function test_employee_cannot_cancel_and_does_not_see_the_button(): void
    {
        $employee = User::factory()->employee()->create();
        $subscription = Subscription::factory()->active()->create();

        $this->actingAs($employee)
            ->get(route('subscribers.show', $subscription->subscriber_id))
            ->assertOk()
            ->assertDontSee(route('subscriptions.cancel', $subscription))
            ->assertDontSee('Cancel subscription');

        $this->actingAs($employee)
            ->patch(route('subscriptions.cancel', $subscription))
            ->assertForbidden();

        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
    }

    public function test_admin_sees_the_cancel_button_only_on_current_subscriptions(): void
    {
        $subscriber = Subscriber::factory()->create();
        $current = Subscription::factory()->for($subscriber)->active()->create();
        $expired = Subscription::factory()->for($subscriber)->expired()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee(route('subscriptions.cancel', $current))
            ->assertDontSee(route('subscriptions.cancel', $expired))
            ->assertSee('Cancel subscription');
    }

    // ---------------------------------------------------------------
    // Open freezes are closed with the subscription
    // ---------------------------------------------------------------

    public function test_cancelling_a_frozen_subscription_ends_its_running_freeze_without_moving_the_end_date(): void
    {
        $admin = User::factory()->admin()->create();
        $subscription = Subscription::factory()->frozen()->create(['starts_on' => '2026-12-01', 'ends_on' => '2026-12-30']);
        $freeze = SubscriptionFreeze::factory()->for($subscription)->running()->create(['starts_on' => '2026-12-06', 'ends_on' => '2026-12-12', 'days' => 7]);

        $this->actingAs($admin)
            ->patch(route('subscriptions.cancel', $subscription))
            ->assertSessionHasNoErrors();

        $freeze->refresh();
        $this->assertSame(FreezeStatus::Ended, $freeze->status);
        $this->assertSame(3, $freeze->days);
        $this->assertSame('2026-12-09', $freeze->unfrozen_on->format('Y-m-d'));
        $this->assertSame($admin->id, $freeze->unfrozen_by);

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->status);
        $this->assertSame('2026-12-30', $subscription->ends_on->format('Y-m-d'));

        // The daily command finds nothing left to do, even after the planned last day.
        $this->travelTo(Carbon::create(2026, 12, 13, 0, 5, 0));
        $this->artisan('subscriptions:update-statuses')->expectsOutput('Started 0 freezes, ended 0 freezes.')->assertSuccessful();

        $this->assertSame(3, $freeze->fresh()->days);
        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->fresh()->status);
        $this->assertSame('2026-12-30', $subscription->fresh()->ends_on->format('Y-m-d'));
    }

    public function test_cancelling_a_subscription_cancels_its_planned_freeze(): void
    {
        $admin = User::factory()->admin()->create();
        $subscription = Subscription::factory()->active()->create(['starts_on' => '2026-12-01', 'ends_on' => '2026-12-30']);
        $freeze = SubscriptionFreeze::factory()->for($subscription)->create(['starts_on' => '2026-12-12', 'ends_on' => '2026-12-14', 'days' => 3]);

        $this->actingAs($admin)
            ->patch(route('subscriptions.cancel', $subscription))
            ->assertSessionHasNoErrors();

        $freeze->refresh();
        $this->assertSame(FreezeStatus::Cancelled, $freeze->status);
        $this->assertSame(0, $freeze->days);
        $this->assertSame($admin->id, $freeze->unfrozen_by);

        $this->travelTo(Carbon::create(2026, 12, 12, 0, 5, 0));
        $this->artisan('subscriptions:update-statuses')->expectsOutput('Started 0 freezes, ended 0 freezes.')->assertSuccessful();

        $this->assertSame(FreezeStatus::Cancelled, $freeze->fresh()->status);
        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->fresh()->status);
        $this->assertSame('2026-12-30', $subscription->fresh()->ends_on->format('Y-m-d'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $subscription = Subscription::factory()->active()->create();

        $this->patch(route('subscriptions.cancel', $subscription))->assertRedirect(route('login'));

        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
    }

    public function test_unknown_subscription_returns_not_found(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->patch(route('subscriptions.cancel', 999999))
            ->assertNotFound();
    }
}
