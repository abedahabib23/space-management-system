<?php

namespace App\Models;

use Database\Factories\SubscriptionUsageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Time a member used from an hours-bundle subscription, in minutes.
 * Deleting is a soft delete that keeps who deleted it (deleted_by) and when.
 */
class SubscriptionUsage extends Model
{
    /** @use HasFactory<SubscriptionUsageFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Nothing is mass-assignable: SubscriptionUsageService sets every column itself.
     */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'used_on' => 'date',
            'minutes' => 'integer',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
