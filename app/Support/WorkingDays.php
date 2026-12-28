<?php

namespace App\Support;

use Carbon\CarbonImmutable;

final class WorkingDays
{
    public static function isOpen(CarbonImmutable $day): bool
    {
        $holidays = config('tanza.holidays');

        return ! $day->isWeekend() && ! in_array($day->format('m-d'), $holidays, true) && ! in_array($day->format('Y-m-d'), $holidays, true);
    }

    public static function add(CarbonImmutable $from, int $days): CarbonImmutable
    {
        for ($day = $from->startOfDay(); $days > 0;) {
            $day = $day->addDay();
            $days -= self::isOpen($day) ? 1 : 0;
        }

        return $day;
    }
}
