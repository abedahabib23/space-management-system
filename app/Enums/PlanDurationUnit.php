<?php

namespace App\Enums;

enum PlanDurationUnit: string
{
    case Days = 'days';
    case Hours = 'hours';

    public function label(): string
    {
        return match ($this) {
            self::Days => __('Counted in days'),
            self::Hours => __('Counted in hours'),
        };
    }
}
