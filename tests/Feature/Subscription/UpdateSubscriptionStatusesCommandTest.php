<?php

namespace Tests\Feature\Subscription;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * AC-9: the daily `subscriptions:update-statuses` command (D-18).
 */
class UpdateSubscriptionStatusesCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 0, 5, 0));
    }

    public function test_command_activates_started_and_expires_ended_subscriptions(): void
    {
        $endedYesterday = Subscription::factory()->active()->create(['starts_on' => today()->subDays(30), 'ends_on' => today()->subDay()]);
        $endsToday = Subscription::factory()->active()->create(['starts_on' => today()->subDays(29), 'ends_on' => today()]);
        $startsToday = Subscription::factory()->scheduled()->create(['starts_on' => today(), 'ends_on' => today()->addDays(29)]);
        $startsTomorrow = Subscription::factory()->scheduled()->create(['starts_on' => today()->addDay(), 'ends_on' => today()->addDays(30)]);

        $this->artisan('subscriptions:update-statuses')
            ->expectsOutput('Activated 1, expired 1.')
            ->assertSuccessful();

        $this->assertSame(SubscriptionStatus::Expired, $endedYesterday->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $endsToday->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $startsToday->fresh()->status);
        $this->assertSame(SubscriptionStatus::Scheduled, $startsTomorrow->fresh()->status);
    }

    public function test_subscription_expires_the_day_after_its_end_date(): void
    {
        $subscription = Subscription::factory()->active()->create(['starts_on' => today()->subDays(29), 'ends_on' => today()]);

        $this->artisan('subscriptions:update-statuses')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);

        $this->travelTo(Carbon::create(2026, 12, 10, 0, 5, 0));

        $this->artisan('subscriptions:update-statuses')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Expired, $subscription->fresh()->status);
    }

    public function test_running_the_command_twice_changes_nothing_more(): void
    {
        $ended = Subscription::factory()->active()->create(['starts_on' => today()->subDays(30), 'ends_on' => today()->subDay()]);
        $started = Subscription::factory()->scheduled()->create(['starts_on' => today(), 'ends_on' => today()->addDays(29)]);

        $this->artisan('subscriptions:update-statuses')->expectsOutput('Activated 1, expired 1.')->assertSuccessful();
        $this->artisan('subscriptions:update-statuses')->expectsOutput('Activated 0, expired 0.')->assertSuccessful();

        $this->assertSame(SubscriptionStatus::Expired, $ended->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $started->fresh()->status);
    }

    public function test_scheduled_subscription_whose_dates_have_both_passed_expires_in_one_run(): void
    {
        $subscription = Subscription::factory()->scheduled()->create([
            'starts_on' => today()->subDays(10),
            'ends_on' => today()->subDays(3),
        ]);

        $this->artisan('subscriptions:update-statuses')
            ->expectsOutput('Activated 1, expired 1.')
            ->assertSuccessful();

        $this->assertSame(SubscriptionStatus::Expired, $subscription->fresh()->status);
    }

    /**
     * An hourly subscription on 2026-12-09 from $from to $to (D-34).
     */
    private function hourly(string $state, string $from, string $to): Subscription
    {
        return Subscription::factory()->hourly()->{$state}()->create([
            'starts_on' => '2026-12-09',
            'ends_on' => '2026-12-09',
            'starts_at' => Carbon::parse('2026-12-09 '.$from),
            'ends_at' => Carbon::parse('2026-12-09 '.$to),
        ]);
    }

    public function test_hourly_subscriptions_start_and_end_at_their_times_and_day_rules_are_unchanged(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 9, 12, 0, 0));

        $startsNow = $this->hourly('scheduled', '12:00', '14:00');
        $startsLaterToday = $this->hourly('scheduled', '12:05', '14:05');
        $endsNow = $this->hourly('active', '10:00', '12:00');
        $endsLaterToday = $this->hourly('active', '11:00', '12:05');
        $dayEndsToday = Subscription::factory()->active()->create(['starts_on' => today()->subDays(29), 'ends_on' => today()]);
        $dayStartsToday = Subscription::factory()->scheduled()->create(['starts_on' => today(), 'ends_on' => today()->addDays(29)]);

        $this->artisan('subscriptions:update-statuses')
            ->expectsOutput('Activated 2, expired 1.')
            ->assertSuccessful();

        $this->assertSame(SubscriptionStatus::Active, $startsNow->fresh()->status);
        $this->assertSame(SubscriptionStatus::Scheduled, $startsLaterToday->fresh()->status);
        $this->assertSame(SubscriptionStatus::Expired, $endsNow->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $endsLaterToday->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $dayEndsToday->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $dayStartsToday->fresh()->status);

        // A second run five minutes later moves only the hourly ones whose time has come.
        $this->travelTo(Carbon::create(2026, 12, 9, 12, 5, 0));

        $this->artisan('subscriptions:update-statuses')
            ->expectsOutput('Activated 1, expired 1.')
            ->assertSuccessful();
        $this->artisan('subscriptions:update-statuses')
            ->expectsOutput('Activated 0, expired 0.')
            ->assertSuccessful();

        $this->assertSame(SubscriptionStatus::Active, $startsLaterToday->fresh()->status);
        $this->assertSame(SubscriptionStatus::Expired, $endsLaterToday->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $startsNow->fresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $dayEndsToday->fresh()->status);
    }

    public function test_scheduled_hourly_subscription_whose_period_has_passed_expires_in_one_run(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 9, 12, 0, 0));
        $subscription = $this->hourly('scheduled', '09:00', '11:00');

        $this->artisan('subscriptions:update-statuses')
            ->expectsOutput('Activated 1, expired 1.')
            ->assertSuccessful();

        $this->assertSame(SubscriptionStatus::Expired, $subscription->fresh()->status);
    }

    public function test_command_is_scheduled_every_five_minutes(): void
    {
        $this->app->make(Kernel::class)->bootstrap();

        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn (Event $event): bool => str_contains((string) $event->command, 'subscriptions:update-statuses'));

        $this->assertCount(1, $events);
        $this->assertSame('*/5 * * * *', $events->first()->expression);
        $this->assertTrue($events->first()->withoutOverlapping);
    }
}
