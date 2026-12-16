<?php

declare(strict_types=1);

namespace App\Domain\Rules;

/**
 * Maps a decimal string onto a severity through ordered bands (PRD 9.2). Bands are pairs of
 * `[bound, severity]`; values are compared with bcmath at scale 4, never as floats.
 */
final class SeverityBands
{
    /**
     * Severity of the first band whose bound is ≥ the value, else `$otherwise`.
     *
     * @param  list<array{0: string|int, 1: int}>  $bands  ascending bounds
     */
    public static function atMost(string $value, array $bands, int $otherwise): int
    {
        foreach ($bands as [$bound, $severity]) {
            if (bccomp($value, (string) $bound, 4) <= 0) {
                return (int) $severity;
            }
        }

        return $otherwise;
    }

    /**
     * Severity of the first band whose bound is > the value, else `$otherwise`.
     *
     * @param  list<array{0: string|int, 1: int}>  $bands  ascending bounds
     */
    public static function below(string $value, array $bands, int $otherwise): int
    {
        foreach ($bands as [$bound, $severity]) {
            if (bccomp($value, (string) $bound, 4) < 0) {
                return (int) $severity;
            }
        }

        return $otherwise;
    }

    /**
     * Severity of the first band whose bound is ≤ the value, or null when the value is under all.
     *
     * @param  list<array{0: string|int, 1: int}>  $bands  descending bounds
     */
    public static function atLeast(string $value, array $bands): ?int
    {
        foreach ($bands as [$bound, $severity]) {
            if (bccomp($value, (string) $bound, 4) >= 0) {
                return (int) $severity;
            }
        }

        return null;
    }
}
