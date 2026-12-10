<?php

namespace Tests\Feature\Subscription;

use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SubscriptionListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    /**
     * @param  array<string, string>  $query
     */
    private function index(array $query = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->employee()->create())
            ->get(route('subscriptions.index', $query))
            ->assertOk()
            ->assertViewIs('subscriptions.index');
    }

    /**
     * @return list<int>
     */
    private function listedIds(TestResponse $response): array
    {
        return collect($response->viewData('subscriptions')->items())->pluck('id')->all();
    }

    private function activeEndingIn(int $days): Subscription
    {
        return Subscription::factory()->active()->create([
            'starts_on' => today()->addDays($days - 29),
            'ends_on' => today()->addDays($days),
        ]);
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

    #[DataProvider('staffRoles')]
    public function test_staff_can_open_the_list(string $role): void
    {
        $subscription = $this->activeEndingIn(3);

        $this->index([], User::factory()->{$role}()->create())
            ->assertViewHas('view', 'near_expiry')
            ->assertSee($subscription->subscriber->full_name)
            ->assertSee('2026-12-12');
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('subscriptions.index'))->assertRedirect(route('login'));
    }

    public function test_near_expiry_lists_active_subscriptions_ending_within_seven_days_inclusive(): void
    {
        $this->activeEndingIn(-1);
        $endsToday = $this->activeEndingIn(0);
        $endsInSeven = $this->activeEndingIn(7);
        $this->activeEndingIn(8);

        foreach (['pendingPayment', 'scheduled', 'frozen', 'cancelled'] as $state) {
            $factory = Subscription::factory();
            ($state === 'pendingPayment' ? $factory : $factory->{$state}())->create([
                'starts_on' => today()->subDays(26),
                'ends_on' => today()->addDays(3),
            ]);
        }

        $this->assertSame([$endsToday->id, $endsInSeven->id], $this->listedIds($this->index()));
        $this->assertSame([$endsToday->id, $endsInSeven->id], $this->listedIds($this->index(['view' => 'near_expiry'])));
    }

    public function test_hourly_subscriptions_show_their_hours_and_are_never_near_expiry(): void
    {
        // Today 10:00–12:00 and 22:00–24:00 (D-34).
        $morning = Subscription::factory()->hourly()->active()->create();
        $evening = Subscription::factory()->hourly()->active()->create([
            'starts_at' => today()->setTime(22, 0),
            'ends_at' => today()->addDay(),
        ]);
        $day = $this->activeEndingIn(3);

        $this->assertSame([$day->id], $this->listedIds($this->index(['view' => 'near_expiry'])));

        $active = $this->index(['view' => 'active']);
        $this->assertEqualsCanonicalizing([$morning->id, $evening->id, $day->id], $this->listedIds($active));
        $active->assertSee('<span dir="ltr">2026-12-09 10:00–12:00</span>', false)
            ->assertSee('<span dir="ltr">2026-12-09 22:00–24:00</span>', false)
            ->assertSee('<span dir="ltr">'.$day->starts_on->format('Y-m-d').'</span>', false);
    }

    public function test_expired_tab_lists_only_expired_subscriptions(): void
    {
        $expired = Subscription::factory()->expired()->create();
        $this->activeEndingIn(-1); // not yet processed by the daily command: still active
        $this->activeEndingIn(2);
        Subscription::factory()->cancelled()->create();

        $this->assertSame([$expired->id], $this->listedIds($this->index(['view' => 'expired'])));
    }

    public function test_pending_payment_tab_lists_only_pending_subscriptions_by_start_date(): void
    {
        $later = Subscription::factory()->create(['starts_on' => today()->addDays(5), 'ends_on' => today()->addDays(34)]);
        $sameDayFirst = Subscription::factory()->create(['starts_on' => today()->addDays(2), 'ends_on' => today()->addDays(31)]);
        $sameDaySecond = Subscription::factory()->create(['starts_on' => today()->addDays(2), 'ends_on' => today()->addDays(31)]);
        $today = Subscription::factory()->create();

        foreach (['scheduled', 'active', 'frozen', 'expired', 'cancelled'] as $state) {
            Subscription::factory()->{$state}()->create();
        }

        $this->index(['view' => 'pending_payment'])
            ->assertViewHas('view', 'pending_payment')
            ->assertViewHas('subscriptions', fn ($page): bool => collect($page->items())->pluck('id')->all()
                === [$today->id, $sameDayFirst->id, $sameDaySecond->id, $later->id]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function endDateTabs(): array
    {
        return [
            'active' => ['active'],
            'frozen' => ['frozen'],
        ];
    }

    #[DataProvider('endDateTabs')]
    public function test_active_and_frozen_tabs_list_only_their_status_by_end_date(string $tab): void
    {
        $later = Subscription::factory()->{$tab}()->create(['ends_on' => today()->addDays(40)]);
        $sameDayFirst = Subscription::factory()->{$tab}()->create(['ends_on' => today()->addDays(3)]);
        $sameDaySecond = Subscription::factory()->{$tab}()->create(['ends_on' => today()->addDays(3)]);
        $soonest = Subscription::factory()->{$tab}()->create(['ends_on' => today()]);

        Subscription::factory()->create();
        foreach (['scheduled', 'active', 'frozen', 'expired', 'cancelled'] as $state) {
            if ($state !== $tab) {
                Subscription::factory()->{$state}()->create();
            }
        }

        $this->assertSame(
            [$soonest->id, $sameDayFirst->id, $sameDaySecond->id, $later->id],
            $this->listedIds($this->index(['view' => $tab]))
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function emptyStatusTabs(): array
    {
        return [
            'pending payment' => ['pending_payment', 'No subscriptions are awaiting payment.'],
            'active' => ['active', 'No active subscriptions.'],
            'frozen' => ['frozen', 'No frozen subscriptions.'],
        ];
    }

    #[DataProvider('emptyStatusTabs')]
    public function test_empty_status_tab_shows_its_message(string $tab, string $message): void
    {
        Subscription::factory()->expired()->create();
        Subscription::factory()->cancelled()->create();

        $this->index(['view' => $tab])
            ->assertSee($message)
            ->assertSee('aria-current="page"', false);
    }

    public function test_status_tab_pagination_keeps_the_view(): void
    {
        $user = User::factory()->create();
        Subscription::factory()
            ->count(SubscriptionService::PER_PAGE + 1)
            ->active()
            ->recycle($user)
            ->create(['ends_on' => today()->addDays(20)]);

        /** @var LengthAwarePaginator $page */
        $page = $this->index(['view' => 'active'])->viewData('subscriptions');

        $this->assertSame(31, $page->total());
        parse_str((string) parse_url($page->url(2), PHP_URL_QUERY), $query);
        $this->assertSame(['view' => 'active', 'page' => '2'], $query);
        $this->assertCount(1, $this->index(['view' => 'active', 'page' => 2])->viewData('subscriptions')->items());
    }

    public function test_invalid_view_redirects_to_the_list(): void
    {
        $this->actingAs(User::factory()->employee()->create())
            ->get(route('subscriptions.index', ['view' => 'all']))
            ->assertRedirect(route('subscriptions.index'))
            ->assertSessionHasErrors('view');
    }

    public function test_list_is_paginated_by_thirty_and_links_keep_the_view(): void
    {
        $user = User::factory()->create();
        Subscription::factory()
            ->count(SubscriptionService::PER_PAGE + 1)
            ->expired()
            ->recycle($user)
            ->create();

        $first = $this->index(['view' => 'expired']);
        /** @var LengthAwarePaginator $page */
        $page = $first->viewData('subscriptions');

        $this->assertSame(30, SubscriptionService::PER_PAGE);
        $this->assertSame(31, $page->total());
        $this->assertCount(30, $page->items());

        parse_str((string) parse_url($page->url(2), PHP_URL_QUERY), $query);
        $this->assertSame(['view' => 'expired', 'page' => '2'], $query);

        $this->assertCount(1, $this->index(['view' => 'expired', 'page' => 2])->viewData('subscriptions')->items());
    }

    // ---------------------------------------------------------------
    // Query count does not grow with the number of rows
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

    public function test_near_expiry_list_query_count_does_not_grow_with_rows(): void
    {
        $user = User::factory()->employee()->create();
        Subscription::factory()->count(3)->active()->create(['ends_on' => today()->addDays(2)]);

        $few = $this->countQueries(fn () => $this->index([], $user)->assertSee('2026-12-11'));

        Subscription::factory()->count(7)->active()->create(['ends_on' => today()->addDays(2)]);

        $many = $this->countQueries(fn () => $this->assertCount(10, $this->listedIds($this->index([], $user))));

        $this->assertSame($few, $many);
    }

    public function test_subscriber_page_query_count_does_not_grow_with_subscriptions(): void
    {
        $user = User::factory()->admin()->create();
        $subscriber = Subscriber::factory()->create();
        Subscription::factory()->count(3)->for($subscriber)->expired()->create();
        // Created before the first count: a current subscription adds one fixed query (D-35 hourly-plan check).
        Subscription::factory()->for($subscriber)->active()->create();

        $show = fn () => $this->actingAs($user)->get(route('subscribers.show', $subscriber))->assertOk();

        $few = $this->countQueries($show);

        Subscription::factory()->count(6)->for($subscriber)->cancelled()->create();

        $many = $this->countQueries($show);

        $this->assertSame(10, $subscriber->subscriptions()->count());
        $this->assertSame($few, $many);
    }
}
