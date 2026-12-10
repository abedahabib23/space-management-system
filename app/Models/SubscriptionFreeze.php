<?php

namespace App\Models;

use App\Enums\FreezeStatus;
use Database\Factories\SubscriptionFreezeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A freeze of a subscription (D-03, D-04). Both end dates count; `days` holds the
 * planned days while planned or running, the actual days once ended, and 0 when cancelled.
 */
class SubscriptionFreeze extends Model
{
    /** @use HasFactory<SubscriptionFreezeFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Nothing is mass-assignable: FreezeService and SubscriptionService set every column.
     */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'unfrozen_on' => 'date',
            'days' => 'integer',
            'status' => FreezeStatus::class,
        ];
    }

    /**
     * Days from the start to the planned last day, both included.
     */
    public function plannedDays(): int
    {
        return (int) $this->starts_on->diffInDays($this->ends_on) + 1;
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by')->withTrashed();
    }

    public function unfrozenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unfrozen_by')->withTrashed();
    }
}
