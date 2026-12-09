<?php

namespace Tests\Feature\Subscription;

use App\Enums\SubscriptionStatus;
use App\Models\Subscriber;
use App\Models\Subscription;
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
