<?php

namespace App\Enums;

enum FreezeStatus: string
{
    case Planned = 'planned';
    case Running = 'running';
    case Ended = 'ended';
    case Cancelled = 'cancelled';

    /**
     * The freezes that still count as open: overlap checks, renewal (D-26) and the daily command.
     *
     * @return array<int, self>
     */
    public static function open(): array
    {
        return [self::Planned, self::Running];
    }

    public function label(): string
    {
        return match ($this) {
            self::Planned => __('Planned'),
            self::Running => __('In effect'),
            self::Ended => __('Ended'),
            self::Cancelled => __('Cancelled'),
        };
    }
}
