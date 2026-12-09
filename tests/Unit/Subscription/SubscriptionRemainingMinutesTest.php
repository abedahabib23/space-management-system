<?php

namespace Tests\Unit\Subscription;

use App\Models\Subscription;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Subscription::remainingMinutes() with the usages_sum_minutes aggregate already loaded
 * (as SubscriberService::find() loads it), so no query runs.
 */
class SubscriptionRemainingMinutesTest extends TestCase
{
    private function subscription(?int $includedMinutes, mixed $usedSum): Subscription
    {
        $subscription = new Subscription;
        $subscription->included_minutes_snapshot = $includedMinutes;
        $subscription->setAttribute('usages_sum_minutes', $usedSum);

        return $subscription;
    }

    public function test_day_plan_has_no_hours_and_no_remaining_minutes(): void
    {
        $subscription = $this->subscription(null, null);

        $this->assertFalse($subscription->isHourBundle());
        $this->assertNull($subscription->remainingMinutes());
    }

    #[DataProvider('balances')]
    public function test_remaining_minutes_is_included_minus_used_and_never_negative(int $included, mixed $used, int $remaining): void
    {
        $subscription = $this->subscription($included, $used);

        $this->assertTrue($subscription->isHourBundle());
        $this->assertSame($remaining, $subscription->remainingMinutes());
    }

    /**
     * @return array<string, array{int, mixed, int}>
     */
    public static function balances(): array
    {
        return [
            'no entries (withSum gives NULL)' => [600, null, 600],
            'partly used' => [600, 150, 450],
            'sum read back as a string' => [600, '150', 450],
            'all used' => [600, 600, 0],
            'used more than included' => [60, 90, 0],
        ];
    }
}
