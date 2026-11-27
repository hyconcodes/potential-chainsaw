<?php

namespace App\Support;

class Formats
{
    /**
     * Compact social counts: 999, 1.2k, 3m.
     */
    public static function count(int $count): string
    {
        if ($count >= 1_000_000) {
            return rtrim(rtrim(number_format($count / 1_000_000, 1, '.', ''), '0'), '.').'m';
        }

        if ($count >= 1_000) {
            return rtrim(rtrim(number_format($count / 1_000, 1, '.', ''), '0'), '.').'k';
        }

        return (string) $count;
    }
}
