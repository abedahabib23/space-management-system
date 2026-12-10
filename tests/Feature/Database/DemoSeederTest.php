<?php

namespace Tests\Feature\Database;

use App\Enums\FreezeStatus;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));

        config(['auth.seed_admin' => [
            'name' => 'Site Admin',
            'email' => 'admin@example.com',
            'password' => 'admin-secret-1',
        ]]);
    }

    public function test_demo_data_covers_every_status_and_list(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(4, User::count());
        $this->assertSame(7, Plan::count());
        $this->assertSame(1, Plan::where('is_active', false)->count());
        $this->assertSame(2, Plan::where('duration_unit', 'hours')->count());
        $this->assertSame(4, Subscription::where('duration_unit_snapshot', 'hours')->count());
        $this->assertSame(30, Subscriber::count());
        $this->assertSame(2, Subscriber::where('is_active', false)->count());

        foreach (SubscriptionStatus::cases() as $status) {
            $this->assertTrue(Subscription::where('status', $status->value)->exists(), "No {$status->value} subscription.");
        }

        $this->assertTrue(Subscription::whereNotNull('previous_subscription_id')->exists());
        $this->assertTrue(Payment::where('status', PaymentStatus::Voided->value)->exists());
        $this->assertSame(
            [FreezeStatus::Ended->value, FreezeStatus::Planned->value, FreezeStatus::Running->value],
            SubscriptionFreeze::distinct()->orderBy('status')->pluck('status')->map(fn (FreezeStatus $status): string => $status->value)->all(),
        );

        // Something ends within 7 days and something is still owed, so those lists aren't empty.
        $this->assertTrue(Subscription::where('status', SubscriptionStatus::Active->value)
            ->whereBetween('ends_on', [today(), today()->addDays(7)])->exists());
        $this->assertTrue(Subscription::where('status', SubscriptionStatus::Expired->value)->get()
            ->contains(fn (Subscription $s): bool => bccomp($s->remainingAmount(), '0', 2) > 0));
    }

    public function test_demo_data_follows_the_business_rules(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (Subscription::all() as $subscription) {
            $remaining = $subscription->remainingAmount();
            $label = "subscription {$subscription->id} ({$subscription->status->value})";

            match ($subscription->status) {
                // Activation and scheduling happen only once fully paid (AC-5).
                SubscriptionStatus::Active, SubscriptionStatus::Scheduled, SubscriptionStatus::Frozen => $this->assertSame('0.00', $remaining, $label),
                SubscriptionStatus::PendingPayment => $this->assertSame(1, bccomp($remaining, '0', 2), $label),
                default => null,
            };

            if (in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::Frozen], true)) {
                $this->assertTrue($subscription->starts_on->lte(today()) && $subscription->ends_on->gte(today()), $label);
            }

            if ($subscription->status === SubscriptionStatus::Scheduled) {
                $this->assertTrue($subscription->starts_on->gt(today()), $label);
            }

            if ($subscription->status === SubscriptionStatus::Expired) {
                $this->assertTrue($subscription->ends_on->lt(today()), $label);
            }

            if ($subscription->status === SubscriptionStatus::Frozen) {
                $this->assertSame(1, $subscription->freezes()->where('status', FreezeStatus::Running->value)->count(), $label);
            }

            $this->assertLessThanOrEqual($subscription->max_freeze_days_snapshot, $subscription->freezeDaysUsed(), $label);
        }

        // Payments are dated from the day the period was added up to today (D-24).
        foreach (Payment::with('subscription')->get() as $payment) {
            $this->assertTrue($payment->paid_on->gte($payment->subscription->created_at->copy()->startOfDay()), "payment {$payment->id}");
            $this->assertTrue($payment->paid_on->lte(today()), "payment {$payment->id}");
        }

        // The data is already what the nightly update would make it.
        $before = Subscription::orderBy('id')->get(['id', 'status', 'ends_on'])->toArray();
        $this->artisan('subscriptions:update-statuses')->assertSuccessful();
        $this->assertSame($before, Subscription::orderBy('id')->get(['id', 'status', 'ends_on'])->toArray());
    }

    public function test_seeding_twice_adds_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);
        $counts = $this->counts();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($counts, $this->counts());
    }

    public function test_production_gets_only_the_admin(): void
    {
        $this->app['env'] = 'production';

        // Called directly: db:seed would stop to ask for confirmation in production.
        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->__invoke();

        $this->assertSame(1, User::count());
        $this->assertSame(0, Plan::count());
        $this->assertSame(0, Subscriber::count());
    }

    public function test_seeded_pages_open_for_the_admin(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@example.com')->sole();

        $this->actingAs($admin)->get(route('dashboard'))->assertOk();

        foreach (['near_expiry', 'pending_payment', 'active', 'frozen', 'expired', 'balance'] as $view) {
            $this->actingAs($admin)->get(route('subscriptions.index', ['view' => $view]))->assertOk();
        }

        foreach (Subscriber::pluck('id') as $id) {
            $this->actingAs($admin)->get(route('subscribers.show', $id))->assertOk();
        }
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        return [
            'users' => User::count(),
            'plans' => Plan::count(),
            'subscribers' => Subscriber::count(),
            'subscriptions' => Subscription::count(),
            'payments' => Payment::count(),
            'freezes' => SubscriptionFreeze::count(),
        ];
    }
}
