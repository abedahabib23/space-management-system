<?php

namespace Tests\Unit\Subscription;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Status transitions owned by SubscriptionService that have no HTTP route yet
 * (markFullyPaid) or run from the daily command (activateDue, expireEnded).
 * Cancel is covered through its route in Tests\Feature\Subscription\CancelSubscriptionTest.
 */
class SubscriptionTransitionsTest extends TestCase
{
    use RefreshDatabase;

    private SubscriptionService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
        $this->service = app(SubscriptionService::class);
    }

    public function test_blocking_statuses_are_the_cancellable_current_ones(): void
    {
        $blocking = [
            SubscriptionStatus::PendingPayment,
            SubscriptionStatus::Scheduled,
            SubscriptionStatus::Active,
            SubscriptionStatus::Frozen,
        ];

        $this->assertSame($blocking, SubscriptionStatus::blocking());

        foreach (SubscriptionStatus::cases() as $status) {
            $expected = in_array($status, $blocking, true);
            $this->assertSame($expected, $status->isCancellable(), $status->value);
            $this->assertSame($expected, $status->isCurrent(), $status->value);
        }
    }

    public function test_paying_a_subscription_that_starts_today_activates_it(): void
    {
        $subscription = Subscription::factory()->create(['starts_on' => today()]);

        $this->service->markFullyPaid($subscription);

        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
    }

    public function test_paying_a_subscription_whose_start_has_passed_activates_it(): void
    {
        $subscription = Subscription::factory()->create([
            'starts_on' => today()->subDays(3),
            'ends_on' => today()->addDays(26),
        ]);

        $this->service->markFullyPaid($subscription);

        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
    }

    public function test_paying_a_subscription_that_starts_later_schedules_it(): void
    {
        $subscription = Subscription::factory()->create([
            'starts_on' => today()->addDay(),
            'ends_on' => today()->addDays(30),
        ]);

        $this->service->markFullyPaid($subscription);

        $this->assertSame(SubscriptionStatus::Scheduled, $subscription->status);
        $this->assertSame(SubscriptionStatus::Scheduled, $subscription->fresh()->status);
    }

    public function test_only_a_subscription_awaiting_payment_can_be_marked_as_paid(): void
    {
        $subscription = Subscription::factory()->active()->create();

        try {
            $this->service->markFullyPaid($subscription);
            $this->fail('Marking an active subscription as paid should be refused.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                ['Only a subscription awaiting payment can be marked as paid.'],
                $exception->errors()['subscription']
            );
        }

        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
    }

    public function test_marking_paid_is_refused_when_the_stored_status_changed_meanwhile(): void
    {
        $subscription = Subscription::factory()->create();
        Subscription::whereKey($subscription->id)->update(['status' => SubscriptionStatus::Cancelled->value]);

        // The in-memory model still says pending_payment; the conditional update must not overwrite the cancellation.
        $this->expectException(ValidationException::class);

        try {
            $this->service->markFullyPaid($subscription);
        } finally {
            $this->assertSame(SubscriptionStatus::Cancelled, $subscription->fresh()->status);
        }
    }

    public function test_activate_due_starts_scheduled_subscriptions_whose_start_has_come(): void
    {
        $startsToday = Subscription::factory()->scheduled()->create(['starts_on' => today(), 'ends_on' => today()->addDays(29)]);
        $startedEarlier = Subscription::factory()->scheduled()->create(['starts_on' => today()->subDays(2), 'ends_on' => today()->addDays(27)]);
        $startsTomorrow = Subscription::factory()->scheduled()->create(['starts_on' => today()->addDay(), 'ends_on' => today()->addDays(30)]);
        $pendingToday = Subscription::factory()->create(['starts_on' => today()]);

        $this->assertSame(2, $this->service->activateDue());

        $this->assertSame(SubscriptionStatus::Active, $startsToday->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $startedEarlier->fresh()->status);
        $this->assertSame(SubscriptionStatus::Scheduled, $startsTomorrow->fresh()->status);
        $this->assertSame(SubscriptionStatus::PendingPayment, $pendingToday->fresh()->status);
    }

    public function test_expire_ended_expires_only_active_subscriptions_that_ended_before_today(): void
    {
        $endedYesterday = Subscription::factory()->active()->create(['starts_on' => today()->subDays(30), 'ends_on' => today()->subDay()]);
        $endsToday = Subscription::factory()->active()->create(['starts_on' => today()->subDays(29), 'ends_on' => today()]);
        $frozenPastEnd = Subscription::factory()->frozen()->create(['starts_on' => today()->subDays(30), 'ends_on' => today()->subDay()]);

        $this->assertSame(1, $this->service->expireEnded());

        $this->assertSame(SubscriptionStatus::Expired, $endedYesterday->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $endsToday->fresh()->status);
        $this->assertSame(SubscriptionStatus::Frozen, $frozenPastEnd->fresh()->status);
    }
}
