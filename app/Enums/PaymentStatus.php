<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Confirmed = 'confirmed';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => __('Confirmed'),
            self::Voided => __('Voided'),
        };
    }
}
