<?php

namespace App\Support;

class Distance
{
    /**
     * Great-circle distance in kilometres between two coordinates.
     */
    public static function kilometres(?float $fromLat, ?float $fromLng, ?float $toLat, ?float $toLng): ?float
    {
        if ($fromLat === null || $fromLng === null || $toLat === null || $toLng === null) {
            return null;
        }

        $earthRadius = 6371.0;

        $latDelta = deg2rad($toLat - $fromLat);
        $lngDelta = deg2rad($toLng - $fromLng);

        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($fromLat)) * cos(deg2rad($toLat)) * sin($lngDelta / 2) ** 2;

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * The short label shown on cards: rounded down to whole kilometres.
     */
    public static function label(?float $kilometres): ?string
    {
        if ($kilometres === null) {
            return null;
        }

        if ($kilometres < 1) {
            return '<1 km';
        }

        return round($kilometres).' km';
    }
}
