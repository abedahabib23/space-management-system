<?php

namespace Tests\Feature\Subscription;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionUsage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RecordSubscriptionUsageTest extends TestCase
{
    use RefreshDatabase;

    private const TOO_MUCH = 'That is more than the time left on this subscription.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    /**
     * An active hours bundle that started on 2026-12-01 and ends on 2026-12-30.
     */
    private function bundle(int $hours = 10, array $attributes = []): Subscription
    {
        return Subscription::factory()->active()->hourBundle($hours)->create(array_merge([
            'starts_on' => Carbon::create(2026, 12, 1),
            'ends_on' => Carbon::create(2026, 12, 30),
        ], $attributes));
    }

    private function used(Subscription $subscription, int $minutes): void
    {
        SubscriptionUsage::factory()->for($subscription)->create(['minutes' => $minutes, 'used_on' => today()]);
    }

    private function record(Subscription $subscription, array $payload, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->employee()->create())
            ->from(route('subscribers.show', $subscription->subscriber_id))
            ->post(route('subscriptions.usages.store', $subscription), array_merge([
                'used_on' => '2026-12-09',
                'hours' => '1',
                'minutes' => '0',
            ], $payload));
    }

    // ---------------------------------------------------------------
    // Success
    // ---------------------------------------------------------------

    public function test_employee_records_hours_and_minutes_as_minutes(): void
    {
        $employee = User::factory()->employee()->create();
        $other = User::factory()->admin()->create();
        $subscription = $this->bundle(10);

        $this->record($subscription, [
            'used_on' => '2026-12-08',
            'hours' => '1',
            'minutes' => '30',
            'created_by' => $other->id,
            'subscription_id' => 999,
        ], $employee)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHas('success', 'Hours Recorded Successfully');

        $usage = SubscriptionUsage::sole();
        $this->assertSame($subscription->id, $usage->subscription_id);
        $this->assertSame(90, $usage->minutes);
        $this->assertSame('2026-12-08', $usage->used_on->format('Y-m-d'));
        $this->assertSame($employee->id, $usage->created_by);
        $this->assertSame(510, $subscription->fresh()->remainingMinutes());

        $this->actingAs($employee)
            ->get(route('subscribers.show', $subscription->subscriber_id))
            ->assertOk()
            ->assertSee('8 h 30 min')
            ->assertSee('1 h 30 min')
            ->assertSee($employee->name);
    }

    public function test_using_exactly_the_remaining_time_is_allowed_and_closes_the_form(): void
    {
        $admin = User::factory()->admin()->create();
        $subscription = $this->bundle(2);
        $this->used($subscription, 90);

        $this->record($subscription, ['hours' => '0', 'minutes' => '30'], $admin)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Hours Recorded Successfully');

        $subscription->refresh();
        $this->assertSame(0, $subscription->remainingMinutes());
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);

        $this->actingAs($admin)
            ->get(route('subscribers.show', $subscription->subscriber_id))
            ->assertOk()
            ->assertSee('All hours are used. The subscription stays active until its end date.')
            ->assertDontSee(route('subscriptions.usages.store', $subscription));

        $this->record($subscription, ['hours' => '0', 'minutes' => '1'], $admin)
            ->assertSessionHasErrors(['minutes' => self::TOO_MUCH]);
        $this->assertSame(2, SubscriptionUsage::count());
    }

    // ---------------------------------------------------------------
    // Refusals by the service
    // ---------------------------------------------------------------

    public function test_day_plan_subscription_is_refused(): void
    {
        $subscription = Subscription::factory()->active()->create();

        $this->record($subscription, [])
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHasErrors(['usage' => 'This subscription has no hours to record.']);

        $this->assertDatabaseCount('subscription_usages', 0);
    }

    public function test_inactive_subscriber_is_refused(): void
    {
        $subscription = $this->bundle();
        $subscription->subscriber->forceFill(['is_active' => false])->save();

        $this->record($subscription, [])
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHasErrors(['usage' => "Hours can't be recorded for an inactive subscriber."]);

        $this->assertDatabaseCount('subscription_usages', 0);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('subscribers.show', $subscription->subscriber_id))
            ->assertOk()
            ->assertSeeText("Hours can't be recorded for an inactive subscriber.")
            ->assertDontSee(route('subscriptions.usages.store', $subscription));
    }

    #[DataProvider('notActiveStates')]
    public function test_subscription_that_is_not_active_is_refused(string $state): void
    {
        $factory = Subscription::factory()->hourBundle(10);
        $subscription = ($state === 'pendingPayment' ? $factory : $factory->{$state}())->create();

        $this->record($subscription, [])
            ->assertSessionHasErrors(['usage' => 'Hours can be recorded only on an active subscription.']);

        $this->assertDatabaseCount('subscription_usages', 0);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function notActiveStates(): array
    {
        return [
            'pending payment' => ['pendingPayment'],
            'scheduled' => ['scheduled'],
            'frozen' => ['frozen'],
            'expired' => ['expired'],
            'cancelled' => ['cancelled'],
        ];
    }

    #[DataProvider('datesOutsideTheSubscription')]
    public function test_date_outside_the_subscription_is_refused(string $usedOn): void
    {
        // Still active: the daily command hasn't expired it yet, so today is after its end date.
        $subscription = $this->bundle(10, [
            'starts_on' => Carbon::create(2026, 11, 10),
            'ends_on' => Carbon::create(2026, 12, 8),
        ]);

        $this->record($subscription, ['used_on' => $usedOn])
            ->assertSessionHasErrors('used_on');

        $this->assertDatabaseCount('subscription_usages', 0);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function datesOutsideTheSubscription(): array
    {
        return [
            'day before the start' => ['2026-11-09'],
            'after the end date' => ['2026-12-09'],
            'in the future' => ['2026-12-10'],
        ];
    }

    public function test_first_and_last_day_of_the_subscription_are_accepted(): void
    {
        $subscription = $this->bundle(10, [
            'starts_on' => Carbon::create(2026, 11, 10),
            'ends_on' => Carbon::create(2026, 12, 9),
        ]);

        $this->record($subscription, ['used_on' => '2026-11-10'])->assertSessionHasNoErrors();
        $this->record($subscription, ['used_on' => '2026-12-09'])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('subscription_usages', 2);
    }

    public function test_zero_time_is_refused(): void
    {
        $subscription = $this->bundle(10);

        $this->record($subscription, ['hours' => '0', 'minutes' => '0'])
            ->assertSessionHasErrors(['minutes' => 'Enter the time used.']);

        $this->assertDatabaseCount('subscription_usages', 0);
    }

    public function test_more_than_the_remaining_time_is_refused(): void
    {
        $subscription = $this->bundle(2);
        $this->used($subscription, 90);

        $this->record($subscription, ['hours' => '0', 'minutes' => '31'])
            ->assertSessionHasErrors(['minutes' => self::TOO_MUCH]);

        $this->assertSame(1, SubscriptionUsage::count());
        $this->assertSame(30, $subscription->fresh()->remainingMinutes());
    }

    // ---------------------------------------------------------------
    // Request validation
    // ---------------------------------------------------------------

    #[DataProvider('invalidPayloads')]
    public function test_invalid_input_is_refused(array $payload, string $errorField): void
    {
        $subscription = $this->bundle(10);

        $this->record($subscription, $payload)
            ->assertRedirect(route('subscribers.show', $subscription->subscriber_id))
            ->assertSessionHasErrors($errorField);

        $this->assertDatabaseCount('subscription_usages', 0);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'missing date' => [['used_on' => ''], 'used_on'],
            'date in another format' => [['used_on' => '09/12/2026'], 'used_on'],
            'non-numeric hours' => [['hours' => 'abc'], 'hours'],
            'negative hours' => [['hours' => '-1'], 'hours'],
            'hours above maximum' => [['hours' => '1000'], 'hours'],
            'fractional hours' => [['hours' => '1.5'], 'hours'],
            'missing minutes' => [['minutes' => ''], 'minutes'],
            'negative minutes' => [['minutes' => '-1'], 'minutes'],
            'sixty minutes' => [['minutes' => '60'], 'minutes'],
        ];
    }

    // ---------------------------------------------------------------
    // Guests
    // ---------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $subscription = $this->bundle(10);

        $this->post(route('subscriptions.usages.store', $subscription), ['used_on' => '2026-12-09', 'hours' => '1', 'minutes' => '0'])
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('subscription_usages', 0);
    }
}
