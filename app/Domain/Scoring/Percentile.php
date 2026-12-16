<?php

declare(strict_types=1);

namespace App\Domain\Scoring;

/**
 * Percentile rank of a value among peers: the share of peers strictly below it, × 100, as a
 * two-decimal string. Values are decimal strings, compared with bcmath.
 */
final class Percentile
{
    /**
     * @param  list<string>  $peerValues
     */
    public static function rank(string $value, array $peerValues): string
    {
        $count = count($peerValues);

        if ($count === 0) {
            return '0.00';
        }

        $below = count(array_filter($peerValues, fn (string $peer): bool => bccomp($peer, $value, 2) < 0));

        return bcdiv(bcmul((string) $below, '100', 4), (string) $count, 2);
    }
}
