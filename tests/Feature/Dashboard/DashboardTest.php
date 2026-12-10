<?php

namespace Tests\Feature\Dashboard;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SM-601 / FR-07 / AC-14: the counts every staff member sees (D-15, D-30) and the
 * Admin-only payment totals for a date range (D-31, D-32), in Asia/Jerusalem (D-19).
 */
class DashboardTest extends TestCase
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
    private function dashboard(User $user, array $query = []): TestResponse
    {
        return $this->actingAs($user)
            ->get(route('dashboard', $query))
            ->assertOk()
            ->assertViewIs('dashboard');
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function employee(): User
    {
        return User::factory()->employee()->create();
    }

    private function money(string $amount): string
    {
        return $amount.' '.config('app.currency');
    }

    private function paidOn(string $date, string $amount = '10.00', PaymentMethod $method = PaymentMethod::Cash): Payment
    {
        return Payment::factory()->create([
            'paid_on' => Carbon::createFromFormat('!Y-m-d', $date),
            'amount' => $amount,
            'method' => $method,
        ]);
    }

    private function activeEndingIn(Subscriber $subscriber, int $days): Subscription
    {
        return Subscription::factory()->for($subscriber)->active()->create([
            'starts_on' => today()->addDays($days - 29),
            'ends_on' => today()->addDays($days),
        ]);
    }

    /**
     * The card is a link to $url showing $label and $count (D-30).
     */
    private function assertCard(TestResponse $response, string $url, string $label, int $count): void
    {
        $pattern = '#<a href="'.preg_quote(e($url), '#').'"[^>]*>\s*<span[^>]*>'.preg_quote(e($label), '#').'</span>\s*<span[^>]*><span dir="ltr">'.$count.'</span>#u';

        $this->assertMatchesRegularExpression($pattern, $response->getContent(), "Card \"{$label}\" should link to {$url} with {$count}.");
    }

    // ---------------------------------------------------------------
    // Counts (all staff)
    // ---------------------------------------------------------------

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
    public function test_staff_see_the_correct_counts_each_linking_to_its_list(string $role): void
    {
        $subscriber = Subscriber::factory()->create();
        Subscriber::factory()->inactive()->create();

        Subscription::factory()->count(2)->for($subscriber)->create(); // pending payment

        $this->activeEndingIn($subscriber, 0);   // near expiry (today)
        $this->activeEndingIn($subscriber, 7);   // near expiry (last day of the window)
        $this->activeEndingIn($subscriber, 8);   // active, outside the window
        $this->activeEndingIn($subscriber, -1);  // active until the daily command runs, not near expiry
        $this->activeEndingIn($subscriber, 20);

        Subscription::factory()->for($subscriber)->frozen()->create(['ends_on' => today()->addDays(3)]); // frozen: never near expiry
        Subscription::factory()->for($subscriber)->expired()->create();

        // Not counted anywhere.
        Subscription::factory()->for($subscriber)->scheduled()->create();
        Subscription::factory()->for($subscriber)->cancelled()->create(['ends_on' => today()->addDays(3)]);

        $response = $this->dashboard(User::factory()->{$role}()->create())
            ->assertViewHas('counts', [
                'subscribers' => 2,
                'pending_payment' => 2,
                'active' => 5,
                'frozen' => 1,
                'expired' => 1,
                'near_expiry' => 2,
            ]);

        $this->assertCard($response, route('subscribers.index'), 'Subscribers', 2);
        $this->assertCard($response, route('subscriptions.index', ['view' => 'near_expiry']), 'Ending within 7 days', 2);
        $this->assertCard($response, route('subscriptions.index', ['view' => 'pending_payment']), 'Pending payment', 2);
        $this->assertCard($response, route('subscriptions.index', ['view' => 'active']), 'Active', 5);
        $this->assertCard($response, route('subscriptions.index', ['view' => 'frozen']), 'Frozen', 1);
        $this->assertCard($response, route('subscriptions.index', ['view' => 'expired']), 'Expired', 1);
    }

    public function test_hourly_subscriptions_count_by_status_but_never_as_ending_soon(): void
    {
        $subscriber = Subscriber::factory()->create();
        $hourly = fn (string $state, int $from) => Subscription::factory()->for($subscriber)->hourly()->{$state}()->create([
            'starts_on' => today(),
            'ends_on' => today(),
            'starts_at' => today()->setTime($from, 0),
            'ends_at' => today()->setTime($from + 2, 0),
        ]);

        // All end today, which would put a day-based active one in the 7-day window.
        $hourly('active', 9);
        $hourly('active', 10);
        $hourly('expired', 6);
        $hourly('scheduled', 14);
        Subscription::factory()->for($subscriber)->hourly()->create(['starts_at' => today()->setTime(16, 0), 'ends_at' => today()->setTime(18, 0)]);

        $this->dashboard($this->employee())
            ->assertViewHas('counts', [
                'subscribers' => 1,
                'pending_payment' => 1,
                'active' => 2,
                'frozen' => 0,
                'expired' => 1,
                'near_expiry' => 0,
            ]);
    }

    public function test_empty_dashboard_shows_zero_counts(): void
    {
        $response = $this->dashboard($this->employee())
            ->assertViewHas('counts', [
                'subscribers' => 0,
                'pending_payment' => 0,
                'active' => 0,
                'frozen' => 0,
                'expired' => 0,
                'near_expiry' => 0,
            ]);

        $this->assertCard($response, route('subscribers.index'), 'Subscribers', 0);
        $this->assertCard($response, route('subscriptions.index', ['view' => 'expired']), 'Expired', 0);
    }

    public function test_empty_dashboard_shows_zero_totals_to_the_admin(): void
    {
        $this->dashboard($this->admin())
            ->assertViewHas('totals', fn (array $totals): bool => $totals['total'] === '0.00'
                && $totals['count'] === 0
                && $totals['owed'] === '0.00'
                && collect($totals['methods'])->every(fn (array $row): bool => $row['total'] === '0.00' && $row['count'] === 0));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    // ---------------------------------------------------------------
    // Admin totals: date range
    // ---------------------------------------------------------------

    public function test_default_range_is_the_first_of_the_month_to_today(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 15, 18, 0, 0));

        $this->paidOn('2026-11-30', '1.00');
        $this->paidOn('2026-12-01', '2.00');
        $this->paidOn('2026-12-15', '4.00');
        $this->paidOn('2026-12-16', '8.00'); // after today (only possible through the factory)

        $response = $this->dashboard($this->admin());
        $totals = $response->viewData('totals');

        $this->assertSame('2026-12-01', $totals['from']->format('Y-m-d'));
        $this->assertSame('2026-12-15', $totals['to']->format('Y-m-d'));
        $this->assertSame('6.00', $totals['total']);
        $this->assertSame(2, $totals['count']);

        $response->assertSee('value="2026-12-01"', false)
            ->assertSee('value="2026-12-15"', false)
            ->assertSee($this->money('6.00'));
    }

    public function test_default_range_on_the_first_of_the_month_is_that_single_day(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 1, 8, 0, 0));

        $this->paidOn('2026-11-30', '1.00');
        $this->paidOn('2026-12-01', '2.00');

        $totals = $this->dashboard($this->admin())->viewData('totals');

        $this->assertSame('2026-12-01', $totals['from']->format('Y-m-d'));
        $this->assertSame('2026-12-01', $totals['to']->format('Y-m-d'));
        $this->assertSame('2.00', $totals['total']);
        $this->assertSame(1, $totals['count']);
    }

    public function test_default_range_uses_the_local_day_in_jerusalem(): void
    {
        // 23:30 UTC on 30 November is already 1 December in Asia/Jerusalem (D-19).
        $this->travelTo(Carbon::create(2026, 11, 30, 23, 30, 0, 'UTC'));

        $this->paidOn('2026-11-30', '1.00');
        $this->paidOn('2026-12-01', '2.00');

        $totals = $this->dashboard($this->admin())->viewData('totals');

        $this->assertSame('2026-12-01', $totals['from']->format('Y-m-d'));
        $this->assertSame('2026-12-01', $totals['to']->format('Y-m-d'));
        $this->assertSame('2.00', $totals['total']);
    }

    public function test_custom_range_includes_both_end_days_only(): void
    {
        $this->paidOn('2026-11-09', '1.00');
        $this->paidOn('2026-11-10', '2.00');
        $this->paidOn('2026-11-15', '4.00');
        $this->paidOn('2026-11-20', '8.00');
        $this->paidOn('2026-11-21', '16.00');

        $response = $this->dashboard($this->admin(), ['from' => '2026-11-10', 'to' => '2026-11-20'])
            ->assertSessionHasNoErrors();
        $totals = $response->viewData('totals');

        $this->assertSame('2026-11-10', $totals['from']->format('Y-m-d'));
        $this->assertSame('2026-11-20', $totals['to']->format('Y-m-d'));
        $this->assertSame('14.00', $totals['total']);
        $this->assertSame(3, $totals['count']);
        $response->assertSee('value="2026-11-10"', false)->assertSee('value="2026-11-20"', false);
    }

    public function test_a_single_day_range_counts_that_day(): void
    {
        $this->paidOn('2026-11-09', '1.00');
        $this->paidOn('2026-11-10', '2.00');
        $this->paidOn('2026-11-11', '4.00');

        $totals = $this->dashboard($this->admin(), ['from' => '2026-11-10', 'to' => '2026-11-10'])->viewData('totals');

        $this->assertSame('2.00', $totals['total']);
        $this->assertSame(1, $totals['count']);
    }

    // ---------------------------------------------------------------
    // Admin totals: amounts
    // ---------------------------------------------------------------

    public function test_totals_count_confirmed_payments_only_split_by_method_with_exact_money(): void
    {
        $this->paidOn('2026-12-02', '0.10');
        $this->paidOn('2026-12-03', '0.20');
        $this->paidOn('2026-12-04', '33.33', PaymentMethod::Card);
        $this->paidOn('2026-12-05', '33.33', PaymentMethod::Card);
        $this->paidOn('2026-12-06', '33.33', PaymentMethod::Card);
        Payment::factory()->voided()->create([
            'paid_on' => Carbon::create(2026, 12, 7),
            'amount' => '500.00',
            'method' => PaymentMethod::BankTransfer,
        ]);

        $response = $this->dashboard($this->admin());
        $totals = $response->viewData('totals');

        $this->assertSame('100.29', $totals['total']);
        $this->assertSame(5, $totals['count']);
        $this->assertSame([
            ['method' => PaymentMethod::Cash, 'total' => '0.30', 'count' => 2],
            ['method' => PaymentMethod::BankTransfer, 'total' => '0.00', 'count' => 0],
            ['method' => PaymentMethod::Card, 'total' => '99.99', 'count' => 3],
        ], $totals['methods']);

        $response->assertSee($this->money('100.29'))
            ->assertSee($this->money('0.30'))
            ->assertSee($this->money('99.99'))
            ->assertSee('5 payments')
            ->assertSee('Bank transfer')
            ->assertDontSee($this->money('500.00'));
    }

    /**
     * D-42: payments were received even if their subscriber is deleted later.
     */
    public function test_totals_for_a_past_range_do_not_change_when_a_subscriber_is_deleted(): void
    {
        $admin = $this->admin();
        $range = ['from' => '2026-11-01', 'to' => '2026-11-30'];
        $subscriber = Subscriber::factory()->create();
        $subscription = Subscription::factory()->for($subscriber)->expired()->create(['price_snapshot' => '60.00', 'created_at' => Carbon::create(2026, 11, 1)]);
        Payment::factory()->for($subscription)->create(['amount' => '25.50', 'paid_on' => Carbon::create(2026, 11, 3), 'method' => PaymentMethod::Cash]);
        Payment::factory()->for($subscription)->create(['amount' => '34.50', 'paid_on' => Carbon::create(2026, 11, 20), 'method' => PaymentMethod::Card]);
        Payment::factory()->for($subscription)->voided()->create(['amount' => '99.00', 'paid_on' => Carbon::create(2026, 11, 21), 'method' => PaymentMethod::Card]);
        $this->paidOn('2026-11-15', '10.00');

        $before = $this->dashboard($admin, $range)->viewData('totals');
        $this->assertSame('70.00', $before['total']);
        $this->assertSame(3, $before['count']);

        $this->actingAs($admin)->delete(route('subscribers.destroy', $subscriber))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($subscriber);

        $after = $this->dashboard($admin, $range)->viewData('totals');
        $this->assertSame($before['total'], $after['total']);
        $this->assertSame($before['count'], $after['count']);
        $this->assertSame($before['methods'], $after['methods']);
    }

    public function test_total_owed_matches_the_balance_tab(): void
    {
        $admin = $this->admin();

        Subscription::factory()->create(['price_snapshot' => '50.00']);                         // owes 50.00

        $partial = Subscription::factory()->active()->create(['price_snapshot' => '100.00']);    // owes 70.00
        Payment::factory()->for($partial)->create(['amount' => '30.00']);
        Payment::factory()->for($partial)->voided()->create(['amount' => '20.00']);

        $voidedBack = Subscription::factory()->active()->create(['price_snapshot' => '40.00']);  // owes 40.00
        Payment::factory()->for($voidedBack)->voided()->create(['amount' => '40.00']);

        $expired = Subscription::factory()->expired()->create(['price_snapshot' => '30.00']);    // owes 25.50
        Payment::factory()->for($expired)->create(['amount' => '4.50']);

        // Owe nothing.
        $paid = Subscription::factory()->active()->create(['price_snapshot' => '50.00']);
        Payment::factory()->for($paid)->create(['amount' => '50.00']);
        $overpaid = Subscription::factory()->active()->create(['price_snapshot' => '10.00']);
        Payment::factory()->for($overpaid)->create(['amount' => '15.00']);
        $floatTrap = Subscription::factory()->active()->create(['price_snapshot' => '0.30']);
        Payment::factory()->for($floatTrap)->create(['amount' => '0.10']);
        Payment::factory()->for($floatTrap)->create(['amount' => '0.20']);
        $thirds = Subscription::factory()->frozen()->create(['price_snapshot' => '99.99']);
        Payment::factory()->count(3)->for($thirds)->create(['amount' => '33.33']);
        Subscription::factory()->cancelled()->create(['price_snapshot' => '60.00']);

        $response = $this->dashboard($admin)
            ->assertSee(route('subscriptions.index', ['view' => 'balance']));
        $owed = $response->viewData('totals')['owed'];

        $balanceTab = $this->actingAs($admin)->get(route('subscriptions.index', ['view' => 'balance']))->assertOk();
        $listed = collect($balanceTab->viewData('subscriptions')->items());
        $listTotal = $listed->reduce(fn (string $sum, Subscription $subscription): string => bcadd($sum, $subscription->remainingAmount(), 2), '0.00');

        $this->assertSame('185.50', $owed);
        $this->assertSame($listTotal, $owed);
        $this->assertCount(4, $listed);
        $response->assertSee($this->money('185.50'));
    }

    // ---------------------------------------------------------------
    // Admin validation
    // ---------------------------------------------------------------

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidRanges(): array
    {
        return [
            'only from' => [['from' => '2026-12-01'], 'to'],
            'only to' => [['to' => '2026-12-01'], 'from'],
            'impossible date' => [['from' => '2026-02-30', 'to' => '2026-03-05'], 'from'],
            'slashed format' => [['from' => '2026-12-01', 'to' => '12/01/2026'], 'to'],
            'to before from' => [['from' => '2026-12-10', 'to' => '2026-12-09'], 'to'],
            'from before 2000' => [['from' => '1999-12-31', 'to' => '2000-01-05'], 'from'],
            'to after 2099' => [['from' => '2099-12-01', 'to' => '2100-01-01'], 'to'],
        ];
    }

    /**
     * @param  array<string, string>  $query
     */
    #[DataProvider('invalidRanges')]
    public function test_admin_invalid_range_redirects_to_the_dashboard_with_errors(array $query, string $field): void
    {
        $this->actingAs($this->admin())
            ->get(route('dashboard', $query))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors($field);
    }

    public function test_admin_range_accepts_the_year_bounds(): void
    {
        $totals = $this->dashboard($this->admin(), ['from' => '2000-01-01', 'to' => '2099-12-31'])
            ->assertSessionHasNoErrors()
            ->viewData('totals');

        $this->assertSame('2000-01-01', $totals['from']->format('Y-m-d'));
        $this->assertSame('2099-12-31', $totals['to']->format('Y-m-d'));
    }

    // ---------------------------------------------------------------
    // Employee: counts only (D-32)
    // ---------------------------------------------------------------

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function employeeQueries(): array
    {
        return [
            'no range' => [[]],
            'valid range' => [['from' => '2026-01-01', 'to' => '2026-12-31']],
            'invalid range' => [['from' => '2026-02-30', 'to' => '12/01/2026']],
            'only one date' => [['from' => '2026-12-01']],
        ];
    }

    /**
     * @param  array<string, string>  $query
     */
    #[DataProvider('employeeQueries')]
    public function test_employee_sees_counts_but_no_payment_totals(array $query): void
    {
        $owing = Subscription::factory()->active()->create(['price_snapshot' => '777.77']);
        $this->paidOn('2026-12-02', '123.45');
        Payment::factory()->for($owing)->create(['amount' => '0.01', 'paid_on' => Carbon::create(2026, 12, 3)]);

        $this->dashboard($this->employee(), $query)
            ->assertSessionHasNoErrors()
            ->assertViewHas('totals', null)
            ->assertViewHas('counts', fn (array $counts): bool => $counts['subscribers'] === 2 && $counts['active'] === 1)
            ->assertDontSee('Total received')
            ->assertDontSee('Total still owed')
            ->assertDontSee('By payment method')
            ->assertDontSee('name="from"', false)
            ->assertDontSee('name="to"', false)
            ->assertDontSee('123.45')
            ->assertDontSee('123.46') // the total
            ->assertDontSee('777.76') // still owed
            ->assertDontSee(config('app.currency'));
    }

    // ---------------------------------------------------------------
    // Arabic
    // ---------------------------------------------------------------

    public function test_dashboard_is_translated_to_arabic(): void
    {
        app()->setLocale('ar');

        $this->dashboard($this->admin())
            ->assertSee('لوحة التحكم')
            ->assertSee('المشتركون')
            ->assertSee('بانتظار الدفع')
            ->assertSee('تنتهي خلال 7 أيام')
            ->assertSee('المبلغ المستلَم')
            ->assertSee('إجمالي المتبقي')
            ->assertSee('حسب طريقة الدفع')
            ->assertDontSee('Total received');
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

    private function seedRows(int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            Subscription::factory()->create();
            $active = $this->activeEndingIn(Subscriber::factory()->create(), 3);
            Payment::factory()->for($active)->create(['amount' => '5.00', 'method' => PaymentMethod::Card]);
            Payment::factory()->for($active)->voided()->create();
            Subscription::factory()->frozen()->create();
            Subscription::factory()->expired()->create();
            Subscription::factory()->cancelled()->create();
        }
    }

    #[DataProvider('staffRoles')]
    public function test_dashboard_query_count_does_not_grow_with_rows(string $role): void
    {
        $user = User::factory()->{$role}()->create();

        $this->seedRows(1);
        $few = $this->countQueries(fn () => $this->dashboard($user));

        $this->seedRows(5);
        $many = $this->countQueries(fn () => $this->dashboard($user)
            ->assertViewHas('counts', fn (array $counts): bool => $counts['near_expiry'] === 6));

        $this->assertSame($few, $many);
    }
}
