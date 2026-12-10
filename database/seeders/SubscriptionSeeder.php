<?php

namespace Database\Seeders;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Demo subscriptions (local only), dated around today so every list has rows: active
 * (some ending within 7 days), frozen, awaiting payment, scheduled, expired,
 * a renewal chain, an open renewal, a cancelled one, a day pass and hourly ones
 * (active now, expired, scheduled, awaiting payment). Snapshots are copied
 * from the plan, as SubscriptionService::startPeriod() does. Statuses here match the
 * payments and freezes PaymentSeeder and SubscriptionFreezeSeeder add next.
 */
class SubscriptionSeeder extends Seeder
{
    /** @var Collection<int, int> */
    private Collection $staffIds;

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('SubscriptionSeeder: demo data is never seeded in production.');

            return;
        }

        if (Subscription::withTrashed()->exists()) {
            $this->command?->warn('SubscriptionSeeder: subscriptions already exist; skipped.');

            return;
        }

        $this->staffIds = User::query()->where('is_active', true)->pluck('id');
        $plans = Plan::query()->get()->keyBy('name');
        $subscribers = Subscriber::query()->orderBy('id')->get()->values();

        if ($this->staffIds->isEmpty() || $subscribers->count() < SubscriberSeeder::COUNT || ! $plans->has(PlanSeeder::HOT_DESK)) {
            $this->command?->warn('SubscriptionSeeder: run UserSeeder, PlanSeeder and SubscriberSeeder first; skipped.');

            return;
        }

        $today = today();
        $hotDesk = $plans[PlanSeeder::HOT_DESK];
        $dedicatedDesk = $plans[PlanSeeder::DEDICATED_DESK];
        $privateOffice = $plans[PlanSeeder::PRIVATE_OFFICE];
        $dayPass = $plans[PlanSeeder::DAY_PASS];

        // 0–9: active hot desks started 2…29 days ago; the last three end within 7 days.
        foreach (range(0, 9) as $i) {
            $this->period($subscribers[$i], $hotDesk, $today->copy()->subDays(2 + $i * 3), SubscriptionStatus::Active);
        }

        // 10–11: active dedicated desks.
        $this->period($subscribers[10], $dedicatedDesk, $today->copy()->subDays(10), SubscriptionStatus::Active);
        $this->period($subscribers[11], $dedicatedDesk, $today->copy()->subDays(4), SubscriptionStatus::Active);

        // 12–13: frozen dedicated desks (the running freeze is added by SubscriptionFreezeSeeder).
        $this->period($subscribers[12], $dedicatedDesk, $today->copy()->subDays(8), SubscriptionStatus::Frozen);
        $this->period($subscribers[13], $dedicatedDesk, $today->copy()->subDays(12), SubscriptionStatus::Frozen);

        // 14–16: awaiting payment, created today.
        $this->period($subscribers[14], $hotDesk, $today->copy(), SubscriptionStatus::PendingPayment, createdAt: $today->copy());
        $this->period($subscribers[15], $dedicatedDesk, $today->copy()->addDays(3), SubscriptionStatus::PendingPayment, createdAt: $today->copy());
        $this->period($subscribers[16], $hotDesk, $today->copy()->addDay(), SubscriptionStatus::PendingPayment, createdAt: $today->copy());

        // 17–18: paid, starting later.
        $this->period($subscribers[17], $hotDesk, $today->copy()->addDays(5), SubscriptionStatus::Scheduled, createdAt: $today->copy()->subDay());
        $this->period($subscribers[18], $privateOffice, $today->copy()->addDays(10), SubscriptionStatus::Scheduled, createdAt: $today->copy()->subDays(2));

        // 19–22: expired; PaymentSeeder leaves a balance on the oldest one of a subscriber with nothing else.
        $this->period($subscribers[19], $hotDesk, $today->copy()->subDays(45), SubscriptionStatus::Expired);
        $this->period($subscribers[20], $dedicatedDesk, $today->copy()->subDays(70), SubscriptionStatus::Expired);
        $this->period($subscribers[21], $hotDesk, $today->copy()->subDays(100), SubscriptionStatus::Expired);
        $this->period($subscribers[22], $hotDesk, $today->copy()->subDays(50), SubscriptionStatus::Expired);

        // 23: a renewal chain — the old period expired, its renewal is active.
        $old = $this->period($subscribers[23], $hotDesk, $today->copy()->subDays(40), SubscriptionStatus::Expired);
        $this->period($subscribers[23], $hotDesk, $old->ends_on->copy()->addDay(), SubscriptionStatus::Active, $old, $old->ends_on->copy()->subDays(3));

        // 24: active with 4 days left and an open renewal awaiting payment.
        $current = $this->period($subscribers[24], $hotDesk, $today->copy()->subDays(25), SubscriptionStatus::Active);
        $this->period($subscribers[24], $hotDesk, $current->ends_on->copy()->addDay(), SubscriptionStatus::PendingPayment, $current, $today->copy());

        // 25: cancelled. 26: a day pass for today. 27: no subscription yet.
        $this->period($subscribers[25], $hotDesk, $today->copy()->subDays(10), SubscriptionStatus::Cancelled);
        $this->period($subscribers[26], $dayPass, $today->copy(), SubscriptionStatus::Active);

        // 28–29: deactivated subscribers with an expired period.
        $this->period($subscribers[28], $hotDesk, $today->copy()->subDays(80), SubscriptionStatus::Expired);
        $this->period($subscribers[29], $hotDesk, $today->copy()->subDays(120), SubscriptionStatus::Expired);

        // Hourly (D-34, D-35), next to fully paid day-based periods so nothing else is owed.
        $meetingRoom = $plans[PlanSeeder::MEETING_ROOM];
        $focusDesk = $plans[PlanSeeder::FOCUS_DESK];

        // 0: a meeting room running now (its hours always contain now and end by midnight), and one that ended yesterday.
        $startsAt = now()->startOfHour()->subHours($meetingRoom->duration_hours - 1)->max($today);
        $this->period($subscribers[0], $meetingRoom, $startsAt->copy()->startOfDay(), SubscriptionStatus::Active, startsAt: $startsAt);
        $this->period($subscribers[0], $meetingRoom, $today->copy()->subDay(), SubscriptionStatus::Expired, startsAt: $today->copy()->subDay()->setTime(15, 0));

        // 1: a focus desk paid for tomorrow morning. 2: a meeting room tomorrow afternoon, awaiting payment.
        $this->period($subscribers[1], $focusDesk, $today->copy()->addDay(), SubscriptionStatus::Scheduled, createdAt: $today->copy(), startsAt: $today->copy()->addDay()->setTime(10, 0));
        $this->period($subscribers[2], $meetingRoom, $today->copy()->addDay(), SubscriptionStatus::PendingPayment, createdAt: $today->copy(), startsAt: $today->copy()->addDay()->setTime(14, 0));
    }

    private function period(Subscriber $subscriber, Plan $plan, Carbon $startsOn, SubscriptionStatus $status, ?Subscription $previous = null, ?Carbon $createdAt = null, ?Carbon $startsAt = null): Subscription
    {
        $subscription = new Subscription;
        $subscription->forceFill([
            'subscriber_id' => $subscriber->id,
            'plan_id' => $plan->id,
            'previous_subscription_id' => $previous?->id,
            'starts_on' => $startsOn,
            'ends_on' => $startsOn->copy()->addDays($plan->duration_days - 1),
            'price_snapshot' => $plan->price,
            'duration_days_snapshot' => $plan->duration_days,
            'max_freeze_days_snapshot' => $plan->max_freeze_days,
            'duration_unit_snapshot' => $plan->duration_unit,
            'duration_hours_snapshot' => $plan->isHourly() ? $plan->duration_hours : null,
            'starts_at' => $plan->isHourly() ? $startsAt : null,
            'ends_at' => $plan->isHourly() ? $startsAt->copy()->addHours($plan->duration_hours) : null,
            'status' => $status,
            'created_by' => $this->staffIds->random(),
        ]);
        // Added on its start day (or earlier for a future start), so payments can be dated then (D-24).
        $subscription->created_at = ($createdAt ?? $startsOn->copy()->min(today()))->copy()->setTime(9, 0);
        $subscription->save();

        return $subscription;
    }
}
