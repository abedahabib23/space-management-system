<?php

namespace Tests\Feature\Subscription;

use App\Models\Payment;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The "Freeze and renewal" section of the subscriber page (SM-505): the freeze form or
 * why not, open freezes with Unfreeze / Cancel freeze, the renew button or why not,
 * the freeze history, and the renewal note on a subscription row.
 */
class FreezeRenewalPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    private function show(Subscriber $subscriber, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->employee()->create())
            ->get(route('subscribers.show', $subscriber))
            ->assertOk();
    }

    /**
     * A paid subscription, so no balance blocks renewal.
     */
    private function paid(Subscriber $subscriber, string $state, array $attributes = []): Subscription
    {
        $subscription = Subscription::factory()->for($subscriber)->{$state}()->create($attributes);
        Payment::factory()->for($subscription)->create(['amount' => $subscription->price_snapshot]);

        return $subscription;
    }

    public function test_active_subscription_shows_the_freeze_form_and_when_it_can_be_renewed(): void
    {
        $subscriber = Subscriber::factory()->create();
        $expired = $this->paid($subscriber, 'expired', ['starts_on' => '2026-10-01', 'ends_on' => '2026-10-30']);
        $subscription = $this->paid($subscriber, 'active', ['starts_on' => '2026-11-30', 'ends_on' => '2026-12-29']);

        $this->show($subscriber)
            ->assertSee('Freeze and renewal')
            ->assertSee(route('subscriptions.freezes.store', $subscription))
            ->assertDontSee(route('subscriptions.freezes.store', $expired))
            ->assertSee('Freeze days used: 0 of 7')
            ->assertSee('This subscription can be renewed from 2026-12-22.')
            ->assertDontSee(route('subscriptions.renew', $subscription))
            ->assertDontSee(route('subscriptions.renew', $expired))
            ->assertSee('No freezes yet.');
    }

    public function test_subscription_near_its_end_without_freeze_days_shows_the_renew_button_and_no_freeze_form(): void
    {
        $subscriber = Subscriber::factory()->create();
        $subscription = $this->paid($subscriber, 'active', ['starts_on' => '2026-11-13', 'ends_on' => '2026-12-12', 'max_freeze_days_snapshot' => 0]);

        $this->show($subscriber)
            ->assertSee(route('subscriptions.renew', $subscription))
            ->assertSee("This subscription's plan doesn't allow freezing.")
            ->assertDontSee(route('subscriptions.freezes.store', $subscription));
    }

    public function test_frozen_subscription_shows_unfreeze_and_why_it_cannot_be_renewed(): void
    {
        $subscriber = Subscriber::factory()->create();
        $subscription = $this->paid($subscriber, 'frozen', ['starts_on' => '2026-11-13', 'ends_on' => '2026-12-12']);
        $freeze = SubscriptionFreeze::factory()->for($subscription)->running()->create();

        $this->show($subscriber)
            ->assertSee(route('freezes.unfreeze', $freeze))
            ->assertSee('Unfreeze')
            ->assertSee('In effect')
            ->assertSee("This subscription is frozen or has a planned freeze, so it can't be renewed.")
            ->assertDontSee(route('subscriptions.freezes.store', $subscription))
            ->assertDontSee(route('subscriptions.renew', $subscription));
    }

    public function test_planned_freeze_shows_cancel_freeze(): void
    {
        $subscriber = Subscriber::factory()->create();
        $subscription = $this->paid($subscriber, 'active', ['starts_on' => '2026-11-30', 'ends_on' => '2026-12-29']);
        $freeze = SubscriptionFreeze::factory()->for($subscription)->create(['starts_on' => '2026-12-12', 'ends_on' => '2026-12-13', 'days' => 2]);

        $this->show($subscriber)
            ->assertSee(route('freezes.unfreeze', $freeze))
            ->assertSee('Cancel freeze')
            ->assertSee('Freeze days used: 2 of 7');
    }

    public function test_freeze_history_and_renewal_note_are_shown(): void
    {
        $subscriber = Subscriber::factory()->create();
        $freezer = User::factory()->employee()->create(['name' => 'Fadi Freezer']);
        $unfreezer = User::factory()->admin()->create(['name' => 'Mona Unfreezer']);
        $old = $this->paid($subscriber, 'active', ['starts_on' => '2026-11-17', 'ends_on' => '2026-12-16']);
        SubscriptionFreeze::factory()->for($old)->ended()->create([
            'starts_on' => '2026-12-04',
            'ends_on' => '2026-12-08',
            'days' => 3,
            'reason' => 'Travelling abroad',
            'performed_by' => $freezer->id,
            'unfrozen_on' => '2026-12-07',
            'unfrozen_by' => $unfreezer->id,
        ]);
        Subscription::factory()->for($subscriber)->create([
            'previous_subscription_id' => $old->id,
            'starts_on' => '2026-12-17',
            'ends_on' => '2027-01-15',
        ]);

        $this->show($subscriber)
            ->assertSee('Freeze history')
            ->assertSeeInOrder(['2026-12-04', '2026-12-08', '3 days', 'Ended', 'Travelling abroad', 'Fadi Freezer', 'Mona Unfreezer', '2026-12-07'])
            ->assertSee('Renewal of the period ending')
            ->assertSee('This subscription already has an open renewal.');
    }

    public function test_hourly_subscription_gets_no_freeze_or_renewal_card(): void
    {
        $subscriber = Subscriber::factory()->create();
        $day = $this->paid($subscriber, 'active', ['starts_on' => '2026-11-30', 'ends_on' => '2026-12-29']);
        // Today 10:00–12:00, running now (D-36).
        $hourly = Subscription::factory()->for($subscriber)->hourly()->active()->create(['price_snapshot' => '0.00']);

        $this->show($subscriber)
            ->assertViewHas('freezeRefusals', fn (array $refusals): bool => array_keys($refusals) === [$day->id])
            ->assertViewHas('renewalRefusals', fn (array $refusals): bool => array_keys($refusals) === [$day->id])
            ->assertSee(route('subscriptions.freezes.store', $day))
            ->assertDontSee(route('subscriptions.freezes.store', $hourly))
            ->assertDontSee(route('subscriptions.renew', $hourly))
            ->assertDontSee("Hourly subscriptions can't be frozen or renewed.")
            ->assertSee('<span dir="ltr">2026-12-09 10:00–12:00</span>', false);
    }

    public function test_section_renders_in_arabic(): void
    {
        app()->setLocale('ar');
        $subscriber = Subscriber::factory()->create();
        $old = $this->paid($subscriber, 'frozen', ['starts_on' => '2026-11-17', 'ends_on' => '2026-12-16']);
        SubscriptionFreeze::factory()->for($old)->running()->create();
        Subscription::factory()->for($subscriber)->create(['previous_subscription_id' => $old->id, 'starts_on' => '2026-12-17', 'ends_on' => '2027-01-15']);

        $this->show($subscriber)
            ->assertSee('التجميد والتجديد')
            ->assertSee('فك التجميد')
            ->assertSee('سجل التجميد')
            ->assertSee('تجديد للفترة المنتهية في');
    }

    public function test_errors_of_a_form_that_is_no_longer_drawn_are_still_shown(): void
    {
        $user = User::factory()->employee()->create();
        $subscriber = Subscriber::factory()->create();
        $cancelled = Subscription::factory()->for($subscriber)->cancelled()->create();
        $freeze = SubscriptionFreeze::factory()->for($cancelled)->cancelled()->create();

        $this->actingAs($user)
            ->from(route('subscribers.show', $subscriber))
            ->followingRedirects()
            ->patch(route('freezes.unfreeze', $freeze))
            ->assertOk()
            ->assertSee('This freeze has already ended or been cancelled.');

        $this->actingAs($user)
            ->from(route('subscribers.show', $subscriber))
            ->followingRedirects()
            ->post(route('subscriptions.renew', $cancelled))
            ->assertOk()
            ->assertSee('Only an active or expired subscription can be renewed.');
    }

    // ---------------------------------------------------------------
    // Query count does not grow with rows
    // ---------------------------------------------------------------

    private function countQueries(callable $request): int
    {
        $count = 0;
        DB::listen(function () use (&$count): void {
            $count++;
        });

        $request();

        return $count;
    }

    public function test_query_count_does_not_grow_with_freezes_or_renewed_periods(): void
    {
        $user = User::factory()->admin()->create();
        $subscriber = Subscriber::factory()->create();
        $current = $this->paid($subscriber, 'active', ['starts_on' => '2026-11-17', 'ends_on' => '2026-12-16']);
        SubscriptionFreeze::factory()->for($current)->ended()->create(['unfrozen_by' => User::factory()]);

        $few = $this->countQueries(fn () => $this->show($subscriber, $user));

        // Older renewed periods, each with its own freezes by different staff.
        $first = $this->paid($subscriber, 'expired', ['starts_on' => '2026-09-18', 'ends_on' => '2026-10-17']);
        $second = $this->paid($subscriber, 'expired', ['starts_on' => '2026-10-18', 'ends_on' => '2026-11-16', 'previous_subscription_id' => $first->id]);
        $current->forceFill(['previous_subscription_id' => $second->id])->save();
        foreach ([$first, $second] as $period) {
            SubscriptionFreeze::factory()->for($period)->ended()->create(['starts_on' => $period->starts_on->copy()->addDays(2), 'ends_on' => $period->starts_on->copy()->addDays(4), 'unfrozen_by' => User::factory()]);
            SubscriptionFreeze::factory()->for($period)->cancelled()->create(['starts_on' => $period->starts_on->copy()->addDays(10), 'ends_on' => $period->starts_on->copy()->addDays(11), 'unfrozen_by' => User::factory()]);
        }
        SubscriptionFreeze::factory()->for($current)->create(['starts_on' => '2026-12-12', 'ends_on' => '2026-12-13', 'days' => 2]);

        $many = $this->countQueries(fn () => $this->show($subscriber, $user)->assertSee('Renewal of the period ending'));

        $this->assertSame(6, SubscriptionFreeze::count());
        $this->assertSame($few, $many);
    }
}
