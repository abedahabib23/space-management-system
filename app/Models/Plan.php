<?php

namespace App\Models;

use App\Enums\PlanDurationUnit;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'price',
        'duration_days',
        'duration_unit',
        'duration_hours',
        'features',
        'max_freeze_days',
    ];

    /**
     * Plan names are unique regardless of case ("Gold" and "gold" are the same name).
     * The database enforces the same rule with a unique index on lower(name), which covers
     * deleted plans too.
     */
    public static function nameTaken(string $name, ?int $ignoreId = null): bool
    {
        return static::withTrashed()
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
    }

    /**
     * Whether a deleted plan has this name (same comparison as nameTaken()).
     */
    public static function nameTakenByDeleted(string $name, ?int $ignoreId = null): bool
    {
        return static::onlyTrashed()
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'duration_days' => 'integer',
            'duration_unit' => PlanDurationUnit::class,
            'duration_hours' => 'integer',
            'max_freeze_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Whether any subscription was made on this plan. Its duration unit is then fixed,
     * so a day-based plan can't turn into an hourly one under its subscribers
     * (a deleted subscriber's subscriptions count too: they come back on restore).
     */
    public function hasSubscriptions(): bool
    {
        return Subscription::withTrashed()->where('plan_id', $this->id)->exists();
    }

    public function isHourly(): bool
    {
        return $this->duration_unit === PlanDurationUnit::Hours;
    }

    /**
     * The plan's length as shown to staff: ":count hours" or ":count days".
     */
    public function durationLabel(): string
    {
        return $this->isHourly()
            ? trans_choice(':count hour|:count hours', $this->duration_hours, ['count' => $this->duration_hours])
            : trans_choice(':count day|:count days', $this->duration_days, ['count' => $this->duration_days]);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
