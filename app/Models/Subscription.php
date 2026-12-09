<?php

namespace App\Models;

use App\Enums\FreezeStatus;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory;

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
            'included_minutes_snapshot' => 'integer',
            'status' => SubscriptionStatus::class,
        ];
    }

    /**
     * Whether this subscription is an hours bundle (minutes copied from the plan).
     */
    public function isHourBundle(): bool
    {
        return $this->included_minutes_snapshot !== null;
    }

    /**
     * Minutes left. Uses the usages_sum_minutes aggregate when it was loaded
     * (withSum gives NULL when there are no rows), otherwise sums in one query.
     */
    public function remainingMinutes(): ?int
    {
        if (! $this->isHourBundle()) {
            return null;
        }

        $used = array_key_exists('usages_sum_minutes', $this->getAttributes())
            ? (int) $this->usages_sum_minutes
            : (int) $this->usages()->sum('minutes');

        return max(0, $this->included_minutes_snapshot - $used);
    }

    /**
     * Whether staff can record time now: an active hours bundle with time left,
     * for an active subscriber (D-20).
     * SubscriptionUsageService::record() checks the same under a row lock.
     */
    public function canRecordUsage(): bool
    {
        return $this->isHourBundle()
            && $this->status === SubscriptionStatus::Active
            && $this->subscriber->is_active
            && $this->remainingMinutes() > 0;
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

    /**
     * The latest date time can be recorded for: today, or the end date if earlier.
     */
    public function lastUsageDate(): Carbon
    {
        return today()->min($this->ends_on);
    }

    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function usages(): HasMany
    {
        return $this->hasMany(SubscriptionUsage::class);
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
