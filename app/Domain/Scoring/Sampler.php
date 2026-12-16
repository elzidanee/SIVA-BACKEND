<?php

declare(strict_types=1);

namespace App\Domain\Scoring;

/**
 * Lane A sampling (PRD 9.3): sampled = crc32(claim_no . SEED) % 100 < SAMPLE_RATE × 100.
 */
final class Sampler
{
    public function isSampled(string $claimNo): bool
    {
        $threshold = (int) round((float) config('siva.sample_rate') * 100);

        return crc32($claimNo.config('siva.seed')) % 100 < $threshold;
    }
}
