<?php

namespace App\Services\Payments;

final class Money
{
    /**
     * Parse a Bachs decimal amount (major units) into kobo.
     */
    public static function toKobo(mixed $amount): ?int
    {
        if (is_int($amount)) {
            return $amount * 100;
        }

        if (! is_string($amount) && ! is_float($amount)) {
            return null;
        }

        $normalized = trim((string) $amount);

        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $normalized)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '0');

        return ((int) $whole) * 100 + (int) str_pad($fraction, 2, '0');
    }

    /**
     * Render kobo as the decimal string Bachs expects.
     */
    public static function toDecimal(int $kobo): string
    {
        return number_format($kobo / 100, 2, '.', '');
    }
}
