<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Subscriber;
use App\Models\Subscription;
use Illuminate\Support\Carbon;

/**
 * Dates are bound as Carbon values, never as 'Y-m-d' strings (see SubscriptionService).
 */
class DashboardService
{
    public function __construct(private readonly SubscriptionService $subscriptionService) {}

    /**
     * @return array{subscribers: int, pending_payment: int, active: int, frozen: int, expired: int, near_expiry: int}
     */
    public function counts(): array
    {
        $statuses = [
            SubscriptionStatus::PendingPayment,
            SubscriptionStatus::Active,
            SubscriptionStatus::Frozen,
            SubscriptionStatus::Expired,
        ];

        $byStatus = Subscription::query()->toBase()
            ->whereIn('status', array_map(fn (SubscriptionStatus $status): string => $status->value, $statuses))
            ->groupBy('status')
            ->selectRaw('status, count(*) as aggregate')
            ->pluck('aggregate', 'status');

        $counts = ['subscribers' => Subscriber::query()->count()];

        foreach ($statuses as $status) {
            $counts[$status->value] = (int) ($byStatus[$status->value] ?? 0);
        }

        $counts['near_expiry'] = $this->subscriptionService->countNearExpiry();

        return $counts;
    }

    /**
     * Confirmed payments by paid_on between the two days inclusive (default: this month up to today).
     *
     * @return array{from: Carbon, to: Carbon, total: string, count: int, methods: list<array{method: PaymentMethod, total: string, count: int}>, owed: string}
     */
    public function paymentTotals(?string $from, ?string $to): array
    {
        $from = $from !== null ? Carbon::createFromFormat('!Y-m-d', $from) : today()->startOfMonth();
        $to = $to !== null ? Carbon::createFromFormat('!Y-m-d', $to) : today();

        // withTrashed: a deleted subscriber's payments were still received (BR-05), so the totals
        // for a past period never change because someone was deleted later.
        $rows = Payment::withTrashed()->toBase()
            ->where('status', PaymentStatus::Confirmed->value)
            ->where('paid_on', '>=', $from)
            // paid_on is always midnight, so <= keeps the last day in (bound as Carbon, see SubscriptionService).
            ->where('paid_on', '<=', $to)
            ->groupBy('method')
            ->selectRaw('method, count(*) as payments_count, sum(amount) as total')
            ->get()
            ->keyBy('method');

        $methods = [];
        $total = '0.00';
        $count = 0;

        foreach (PaymentMethod::cases() as $method) {
            $row = $rows->get($method->value);
            $methodTotal = Payment::money($row?->total);
            $methodCount = (int) ($row?->payments_count ?? 0);

            $methods[] = ['method' => $method, 'total' => $methodTotal, 'count' => $methodCount];
            $total = bcadd($total, $methodTotal, 2);
            $count += $methodCount;
        }

        return [
            'from' => $from,
            'to' => $to,
            'total' => $total,
            'count' => $count,
            'methods' => $methods,
            'owed' => $this->subscriptionService->totalOwed(),
        ];
    }
}
