<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case PendingPayment = 'pending_payment';
    case Scheduled = 'scheduled';
    case Active = 'active';
    case Frozen = 'frozen';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PendingPayment => __('Pending payment'),
            self::Scheduled => __('Scheduled'),
            self::Active => __('Active'),
            self::Frozen => __('Frozen'),
            self::Expired => __('Expired'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function isCancellable(): bool
    {
        return in_array($this, [self::PendingPayment, self::Scheduled, self::Active, self::Frozen], true);
    }

    /**
     * Not finished yet: awaiting payment, paid and waiting for its start, running or frozen.
     * Shown as "current" on the subscriber page.
     */
    public function isCurrent(): bool
    {
        return in_array($this, self::blocking(), true);
    }

    /**
     * The statuses that stop a subscriber from getting a new subscription (D-06).
     * Scheduled counts too: it becomes active on its start date, which would leave
     * two active subscriptions (BR-01). Renewal (Phase 5) gets its own path.
     *
     * @return array<int, self>
     */
    public static function blocking(): array
    {
        return [self::PendingPayment, self::Scheduled, self::Active, self::Frozen];
    }
}
