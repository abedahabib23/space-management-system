<?php

namespace Tests\Feature\Subscription;

use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionUsage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The "Hours left" column and the "Hours usage" panel on the subscriber page.
 */
class SubscriberHoursPageTest extends TestCase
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

    public function test_day_plan_shows_unlimited_and_no_hours_panel(): void
    {
        $subscriber = Subscriber::factory()->create();
        Subscription::factory()->for($subscriber)->active()->create();
        $pastBundle = Subscription::factory()->for($subscriber)->expired()->hourBundle(5)->create();
        SubscriptionUsage::factory()->for($pastBundle)->create(['minutes' => 45]);

        $this->show($subscriber)
            ->assertSee('Hours left')
            ->assertSee('Unlimited')
            ->assertSee('4 h 15 min')
            ->assertDontSee('Hours usage');
    }

    public function test_bundle_shows_remaining_of_included_and_the_entries(): void
    {
        $subscriber = Subscriber::factory()->create();
        $subscription = Subscription::factory()->for($subscriber)->active()->hourBundle(10)->create();
        $recorder = User::factory()->employee()->create(['name' => 'Desk Clerk']);
        SubscriptionUsage::factory()->for($subscription)->create(['minutes' => 120, 'created_by' => $recorder->id]);
        SubscriptionUsage::factory()->for($subscription)->create(['minutes' => 30, 'created_by' => $recorder->id]);

        $this->show($subscriber)
            ->assertDontSee('Unlimited')
            ->assertSee('Hours usage')
            ->assertSeeInOrder(['7 h 30 min', 'left of', '10 h'])
            ->assertSee('Desk Clerk')
            ->assertSee('30 min')
            ->assertSee(route('subscriptions.usages.store', $subscription));
    }

    public function test_pending_bundle_shows_the_panel_without_the_form(): void
    {
        $subscriber = Subscriber::factory()->create();
        $subscription = Subscription::factory()->for($subscriber)->hourBundle(10)->create();

        $this->show($subscriber)
            ->assertSee('Hours usage')
            ->assertSee('Hours can be recorded once the subscription is active.')
            ->assertSee('No hours recorded yet.')
            ->assertDontSee(route('subscriptions.usages.store', $subscription));
    }

    public function test_hours_render_in_arabic(): void
    {
        app()->setLocale('ar');
        $subscriber = Subscriber::factory()->create();
        $subscription = Subscription::factory()->for($subscriber)->active()->hourBundle(10)->create();
        SubscriptionUsage::factory()->for($subscription)->create(['minutes' => 150]);

        $this->show($subscriber)
            ->assertSee('الساعات المتبقية')
            ->assertSee('استخدام الساعات')
            ->assertSee('7 س 30 د');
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

    public function test_query_count_does_not_grow_with_usage_entries(): void
    {
        $user = User::factory()->admin()->create();
        $subscriber = Subscriber::factory()->create();
        $subscription = Subscription::factory()->for($subscriber)->active()->hourBundle(100)->create();
        SubscriptionUsage::factory()->count(3)->for($subscription)->create(['created_by' => $user->id]);

        $few = $this->countQueries(fn () => $this->show($subscriber, $user));

        // Entries recorded by different staff members, so the creator lookup is exercised too.
        SubscriptionUsage::factory()->count(7)->for($subscription)->create();

        $many = $this->countQueries(fn () => $this->show($subscriber, $user));

        $this->assertSame(10, $subscription->usages()->count());
        $this->assertSame($few, $many);
    }

    public function test_query_count_does_not_grow_with_hours_bundle_subscriptions(): void
    {
        $user = User::factory()->admin()->create();
        $subscriber = Subscriber::factory()->create();
        $current = Subscription::factory()->for($subscriber)->active()->hourBundle(10)->create();
        SubscriptionUsage::factory()->for($current)->create();
        Subscription::factory()->for($subscriber)->expired()->hourBundle(5)->create();

        $few = $this->countQueries(fn () => $this->show($subscriber, $user));

        // Past bundles, some never used.
        Subscription::factory()->count(3)->for($subscriber)->expired()->hourBundle(5)->create();
        Subscription::factory()->count(2)->for($subscriber)->cancelled()->hourBundle(5)->create();

        $many = $this->countQueries(fn () => $this->show($subscriber, $user));

        $this->assertSame(7, $subscriber->subscriptions()->count());
        $this->assertSame($few, $many);
    }
}
