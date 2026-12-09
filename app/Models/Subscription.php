<?php

namespace App\Models;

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
}
