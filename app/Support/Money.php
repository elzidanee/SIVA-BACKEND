<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Exact Rupiah arithmetic on decimal strings with two places (PRD 0.8), using bcmath.
 */
final class Money
{
    public static function normalize(string|int $amount): string
    {
        return bcadd((string) $amount, '0', 2);
    }

    public static function add(string ...$amounts): string
    {
        $total = '0.00';

        foreach ($amounts as $amount) {
            $total = bcadd($total, $amount, 2);
        }

        return $total;
    }

    public static function multiply(string $amount, int $qty): string
    {
        return bcmul($amount, (string) $qty, 2);
    }

    public static function compare(string $left, string $right): int
    {
        return bccomp($left, $right, 2);
    }

    /**
     * Ratio left / right as a decimal string with the given scale. Right must be positive.
     */
    public static function ratio(string $left, string $right, int $scale = 4): string
    {
        return bcdiv($left, $right, $scale);
    }

    /**
     * Absolute difference |left - right| relative to `base`, as a percentage string (scale 4).
     */
    public static function percentDifference(string $left, string $right, string $base): string
    {
        $difference = ltrim(bcsub($left, $right, 2), '-');

        return bcdiv(bcmul($difference, '100', 4), $base, 4);
    }
}
