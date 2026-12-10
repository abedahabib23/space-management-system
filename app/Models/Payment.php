<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A manual payment on one subscription. Never edited or deleted (BR-05):
 * a wrong payment is voided, keeping who voided it, when and why. It is soft deleted
 * only together with its subscriber (and restored with them).
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Nothing is mass-assignable: PaymentService sets every column itself.
     */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_on' => 'date',
            'voided_at' => 'datetime',
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
        ];
    }

    /**
     * Normalizes a money value to a 2-decimal string. Database sums come back as
     * int, float (SQLite) or numeric string (PostgreSQL), or NULL when there are no rows.
     */
    public static function money(int|float|string|null $value): string
    {
        // bcadd truncates; a float sum (SQLite) is rounded to cents first.
        if (is_float($value)) {
            $value = number_format($value, 2, '.', '');
        }

        return bcadd((string) ($value ?? 0), '0', 2);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by')->withTrashed();
    }
}
