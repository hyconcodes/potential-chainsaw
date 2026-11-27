<?php

namespace App\Support;

use Carbon\CarbonInterface;

class TimeAgo
{
    /**
     * Short social timestamps: now, 5m, 3h, 2d, Nov 26, Nov 26, 2025.
     */
    public static function short(CarbonInterface $at, ?CarbonInterface $now = null): string
    {
        $now ??= now();

        if ($at->greaterThanOrEqualTo($now)) {
            return 'now';
        }

        $seconds = (int) $at->diffInSeconds($now);

        if ($seconds < 60) {
            return 'now';
        }

        if ($seconds < 3600) {
            return intdiv($seconds, 60).'m';
        }

        if ($seconds < 86400) {
            return intdiv($seconds, 3600).'h';
        }

        if ($seconds < 604800) {
            return intdiv($seconds, 86400).'d';
        }

        return $at->year === $now->year
            ? $at->format('M j')
            : $at->format('M j, Y');
    }
}
