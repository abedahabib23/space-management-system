<?php

namespace App\Models;

use App\Enums\FreezeStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlanDurationUnit;
use App\Enums\SubscriptionStatus;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Nothing is mass-assignable: SubscriptionService sets every column itself
     * (snapshots from the plan, status through transitions).
     */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'price_snapshot' => 'decimal:2',
            'duration_days_snapshot' => 'integer',
            'max_freeze_days_snapshot' => 'integer',
            'duration_unit_snapshot' => PlanDurationUnit::class,
            'duration_hours_snapshot' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => SubscriptionStatus::class,
        ];
    }

    public function isHourly(): bool
    {
        return $this->duration_unit_snapshot === PlanDurationUnit::Hours;
    }

    /**
     * The hours of an hourly subscription, as "10:00–12:00" ("22:00–24:00" when it ends at
     * midnight); null for a day-based one.
     */
    public function timeRange(): ?string
    {
        if (! $this->isHourly() || $this->starts_at === null || $this->ends_at === null) {
            return null;
        }

        $end = $this->ends_at->isSameDay($this->starts_at) ? $this->ends_at->format('H:i') : '24:00';

        return $this->starts_at->format('H:i').'–'.$end;
    }

    /**
     * Total of the confirmed payments, as a 2-decimal string. Uses the paid_sum aggregate
     * when it was loaded (withSum gives NULL when there are no rows), otherwise sums in one query.
     */
    public function paidAmount(): string
    {
        $paid = array_key_exists('paid_sum', $this->getAttributes())
            ? $this->paid_sum
            : $this->payments()->where('status', PaymentStatus::Confirmed->value)->sum('amount');

        return Payment::money($paid);
    }

    /**
     * What is still owed: the price snapshot minus the confirmed payments, never below zero.
     */
    public function remainingAmount(): string
    {
        $remaining = bcsub(Payment::money($this->price_snapshot), $this->paidAmount(), 2);

        return bccomp($remaining, '0', 2) > 0 ? $remaining : '0.00';
    }

    /**
     * Whether staff can record a payment now: not cancelled and something is still owed (D-21).
     * PaymentService::record() checks the same under a row lock.
     */
    public function canReceivePayment(): bool
    {
        return $this->status !== SubscriptionStatus::Cancelled
            && bccomp($this->remainingAmount(), '0', 2) > 0;
    }

    /**
     * Freeze days taken: planned or actual days of every freeze that isn't cancelled (D-04).
     * Uses the freezes relation when it was loaded, otherwise sums in one query.
     */
    public function freezeDaysUsed(): int
    {
        if ($this->relationLoaded('freezes')) {
            return (int) $this->freezes
                ->reject(fn (SubscriptionFreeze $freeze): bool => $freeze->status === FreezeStatus::Cancelled)
                ->sum('days');
        }

        return (int) $this->freezes()
            ->where('status', '!=', FreezeStatus::Cancelled->value)
            ->sum('days');
    }

    public function freezeDaysLeft(): int
    {
        return max(0, $this->max_freeze_days_snapshot - $this->freezeDaysUsed());
    }

    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    /**
     * A deleted plan still names the subscriptions made on it.
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class)->withTrashed();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function freezes(): HasMany
    {
        return $this->hasMany(SubscriptionFreeze::class);
    }
}
