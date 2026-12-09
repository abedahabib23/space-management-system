<?php

namespace Tests\Feature\Payment;

use App\Models\Payment;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * What staff see about payments: the balance per subscription and in total on the
 * subscriber page (AC-6), the payment history with voided rows, and the
 * "Has remaining balance" tab of the subscriptions list (D-22).
 */
class PaymentPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    private function show(Subscriber $subscriber, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->admin()->create())
            ->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertViewIs('subscribers.show');
    }

    private function balanceTab(?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->employee()->create())
            ->get(route('subscriptions.index', ['view' => 'balance']))
            ->assertOk()
            ->assertViewHas('view', 'balance');
    }

    /**
     * @return list<int>
     */
    private function listedIds(TestResponse $response): array
    {
        return collect($response->viewData('subscriptions')->items())->pluck('id')->all();
    }

    private function money(string $amount): string
    {
        return $amount.' '.config('app.currency');
    }

    // ---------------------------------------------------------------
    // Subscriber page
    // ---------------------------------------------------------------

    public function test_subscriber_page_shows_exact_balances_after_partial_payments_and_a_void(): void
    {
        $subscriber = Subscriber::factory()->create();
        $recorder = User::factory()->employee()->create(['name' => 'Rana Recorder']);
        $voider = User::factory()->admin()->create(['name' => 'Omar Voider']);

        $current = Subscription::factory()->for($subscriber)->active()->create(['price_snapshot' => '100.00']);
        Payment::factory()->for($current)->create(['amount' => '30.00', 'recorded_by' => $recorder->id]);
        Payment::factory()->for($current)->create(['amount' => '20.50']);
        Payment::factory()->for($current)->voided()->create([
            'amount' => '15.00',
            'voided_by' => $voider->id,
            'void_reason' => 'Entered twice.',
        ]);

        $old = Subscription::factory()->for($subscriber)->expired()->create(['price_snapshot' => '30.00']);
        Payment::factory()->for($old)->create(['amount' => '10.00']);

        // Cancelled: nothing is owed on it, so it is left out of the total.
        Subscription::factory()->for($subscriber)->cancelled()->create(['price_snapshot' => '40.00', 'starts_on' => today()->subDays(90)]);

        $response = $this->show($subscriber)
            ->assertViewHas('totalRemaining', '69.50')
            ->assertSee($this->money('69.50'))
            ->assertSee($this->money('50.50'))
            ->assertSee($this->money('49.50'))
            ->assertSee($this->money('20.00'))
            ->assertSee('Rana Recorder')
            ->assertSeeText('Voided')
            ->assertSee('Entered twice.')
            ->assertSee('Omar Voider')
            ->assertSee('2026-12-09 10:00');

        $this->assertCount(4, $response->viewData('payments'));
        $this->assertSame('49.50', $current->fresh()->remainingAmount());
    }

    public function test_page_without_payments_shows_the_empty_history(): void
    {
        $subscriber = Subscriber::factory()->create();

        $this->show($subscriber)
            ->assertViewHas('totalRemaining', '0.00')
            ->assertSee('No payments yet.');
    }

    // ---------------------------------------------------------------
    // "Has remaining balance" tab
    // ---------------------------------------------------------------

    public function test_balance_tab_lists_only_subscriptions_that_are_not_cancelled_and_still_owed(): void
    {
        $unpaid = Subscription::factory()->create(['price_snapshot' => '50.00']);

        $partial = Subscription::factory()->active()->create(['price_snapshot' => '50.00']);
        Payment::factory()->for($partial)->create(['amount' => '20.00']);

        $voidedBack = Subscription::factory()->active()->create(['price_snapshot' => '50.00']);
        Payment::factory()->for($voidedBack)->voided()->create(['amount' => '50.00']);

        $expiredOwing = Subscription::factory()->expired()->create(['price_snapshot' => '50.00']);

        // Left out.
        Subscription::factory()->cancelled()->create(['price_snapshot' => '50.00']);
        $paid = Subscription::factory()->active()->create(['price_snapshot' => '50.00']);
        Payment::factory()->for($paid)->create(['amount' => '50.00']);
        $floatTrap = Subscription::factory()->active()->create(['price_snapshot' => '0.80']);
        Payment::factory()->for($floatTrap)->create(['amount' => '0.70']);
        Payment::factory()->for($floatTrap)->create(['amount' => '0.10']);
        $thirds = Subscription::factory()->frozen()->create(['price_snapshot' => '99.99']);
        Payment::factory()->count(3)->for($thirds)->create(['amount' => '33.33']);

        $response = $this->balanceTab()
            ->assertSee($partial->subscriber->full_name)
            ->assertSee($this->money('30.00'));

        $this->assertEqualsCanonicalizing(
            [$unpaid->id, $partial->id, $voidedBack->id, $expiredOwing->id],
            $this->listedIds($response)
        );
    }

    public function test_balance_tab_without_rows_shows_the_empty_message(): void
    {
        $paid = Subscription::factory()->active()->create(['price_snapshot' => '50.00']);
        Payment::factory()->for($paid)->create(['amount' => '50.00']);

        $this->balanceTab()->assertSee('No subscriptions have a remaining balance.');
    }

    // ---------------------------------------------------------------
    // Arabic
    // ---------------------------------------------------------------

    public function test_payments_section_is_translated_to_arabic(): void
    {
        app()->setLocale('ar');
        $subscriber = Subscriber::factory()->create();
        $subscription = Subscription::factory()->for($subscriber)->active()->create(['price_snapshot' => '50.00']);
        Payment::factory()->for($subscription)->voided()->create();

        $this->show($subscriber)
            ->assertSee('الرصيد المتبقي')
            ->assertSee('تسجيل الدفعة')
            ->assertSee('نقدًا')
            ->assertSee('ملغاة');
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

    public function test_subscriber_page_query_count_does_not_grow_with_payments_or_subscriptions(): void
    {
        $admin = User::factory()->admin()->create();
        $subscriber = Subscriber::factory()->create();
        $current = Subscription::factory()->for($subscriber)->active()->create(['price_snapshot' => '500.00']);
        Payment::factory()->for($current)->create();
        Payment::factory()->for($current)->voided()->create();

        $few = $this->countQueries(fn () => $this->show($subscriber, $admin));

        // Different recorders and voiders on every row, across several subscriptions.
        Payment::factory()->count(3)->for($current)->create();
        Payment::factory()->for($current)->voided()->create();
        $old = Subscription::factory()->for($subscriber)->expired()->create(['price_snapshot' => '500.00']);
        Payment::factory()->count(2)->for($old)->create();
        Payment::factory()->for($old)->voided()->create();
        Subscription::factory()->for($subscriber)->cancelled()->create();

        $many = $this->countQueries(fn () => $this->show($subscriber, $admin));

        $this->assertSame(9, Payment::count());
        $this->assertSame($few, $many);
    }

    public function test_balance_tab_query_count_does_not_grow_with_rows(): void
    {
        $user = User::factory()->employee()->create();
        $owing = function (int $count): void {
            Subscription::factory()->count($count)->active()->create(['price_snapshot' => '50.00'])
                ->each(function (Subscription $subscription): void {
                    Payment::factory()->for($subscription)->create(['amount' => '10.00']);
                    Payment::factory()->for($subscription)->voided()->create(['amount' => '10.00']);
                });
        };

        $owing(2);
        $few = $this->countQueries(fn () => $this->assertCount(2, $this->listedIds($this->balanceTab($user))));

        $owing(6);
        $many = $this->countQueries(fn () => $this->assertCount(8, $this->listedIds($this->balanceTab($user))));

        $this->assertSame($few, $many);
    }
}
