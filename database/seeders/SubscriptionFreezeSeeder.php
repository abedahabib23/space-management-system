<?php

namespace Database\Seeders;

use App\Enums\FreezeStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Demo freezes (local only), matching the statuses SubscriptionSeeder set:
 * - every frozen period gets the running freeze that froze it (from 2 days ago to 4 days ahead);
 * - the first active desk that started 10+ days ago gets an ended 3-day freeze, and its end
 *   date moves by those 3 days (D-03), as the daily command would have done;
 * - the next active desk with 10+ days left gets a planned freeze starting in 3 days.
 * Periods with a renewal are left alone (D-26).
 */
class SubscriptionFreezeSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('SubscriptionFreezeSeeder: demo data is never seeded in production.');

            return;
        }

        if (SubscriptionFreeze::withTrashed()->exists()) {
            $this->command?->warn('SubscriptionFreezeSeeder: freezes already exist; skipped.');

            return;
        }

        $staffIds = User::query()->where('is_active', true)->pluck('id');
        $today = today();

        $renewedIds = Subscription::query()->whereNotNull('previous_subscription_id')->pluck('previous_subscription_id')->all();
        $desks = Subscription::query()
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Frozen->value])
            ->where('max_freeze_days_snapshot', '>', 0)
            ->whereNotIn('id', $renewedIds)
            ->whereNull('previous_subscription_id')
            ->orderBy('id')
            ->get();

        foreach ($desks->where('status', SubscriptionStatus::Frozen) as $frozen) {
            $this->freeze($frozen, $today->copy()->subDays(2), $today->copy()->addDays(4), FreezeStatus::Running, $staffIds->random(), 'Travelling for work.');
        }

        $active = $desks->where('status', SubscriptionStatus::Active);

        $ended = $active->first(fn (Subscription $s): bool => $s->starts_on->lte($today->copy()->subDays(10)));

        if ($ended !== null) {
            $startsOn = $ended->starts_on->copy()->addDays(2);
            $this->freeze($ended, $startsOn, $startsOn->copy()->addDays(2), FreezeStatus::Ended, $staffIds->random(), 'Sick leave.');
            $ended->forceFill(['ends_on' => $ended->ends_on->copy()->addDays(3)])->save();
        }

        $planned = $active->first(fn (Subscription $s): bool => ! $s->is($ended) && $s->ends_on->gte($today->copy()->addDays(10)));

        if ($planned !== null) {
            $this->freeze($planned, $today->copy()->addDays(3), $today->copy()->addDays(5), FreezeStatus::Planned, $staffIds->random(), null);
        }
    }

    private function freeze(Subscription $subscription, Carbon $startsOn, Carbon $endsOn, FreezeStatus $status, int $performedBy, ?string $reason): void
    {
        $freeze = new SubscriptionFreeze;
        $freeze->forceFill([
            'subscription_id' => $subscription->id,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'status' => $status,
            'reason' => $reason,
            'performed_by' => $performedBy,
        ]);
        $freeze->days = $freeze->plannedDays();
        $freeze->save();
    }
}
