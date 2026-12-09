<?php

namespace App\Models;

use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'price',
        'duration_days',
        'included_hours',
        'features',
        'max_freeze_days',
    ];

    /**
     * Plan names are unique regardless of case ("Gold" and "gold" are the same name).
     * The database enforces the same rule with a unique index on lower(name).
     */
    public static function nameTaken(string $name, ?int $ignoreId = null): bool
    {
        return static::query()
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'duration_days' => 'integer',
            'included_hours' => 'integer',
            'max_freeze_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * An hours bundle gives a number of hours to use within the duration;
     * otherwise the plan gives unlimited access during its days.
     */
    public function isHourBundle(): bool
    {
        return $this->included_hours !== null;
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
