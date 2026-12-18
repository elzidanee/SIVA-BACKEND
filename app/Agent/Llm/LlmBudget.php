<?php

declare(strict_types=1);

namespace App\Agent\Llm;

use Carbon\CarbonImmutable;

/**
 * Time budget and circuit breaker for the LLM calls of one agent loop (PRD 10.7, 15). While a loop
 * runs, LLM calls stop once the budget is spent or once the LLM was found unavailable; every caller
 * then uses its deterministic fallback, so a slow or failing LLM cannot keep the run past the job
 * timeout. Outside a loop nothing is limited.
 */
final class LlmBudget
{
    private ?float $deadline = null;

    private ?string $unavailableReason = null;

    public function start(int $seconds): void
    {
        $this->deadline = $seconds > 0 ? self::now() + $seconds : null;
        $this->unavailableReason = null;
    }

    public function stop(): void
    {
        $this->deadline = null;
        $this->unavailableReason = null;
    }

    /**
     * @throws LlmUnavailableException when the budget is spent or the LLM already failed in this loop
     */
    public function assertAvailable(): void
    {
        if ($this->unavailableReason !== null) {
            throw new LlmUnavailableException("LLM dilewati: {$this->unavailableReason}");
        }

        if ($this->deadline !== null && self::now() >= $this->deadline) {
            $this->unavailableReason = 'anggaran waktu LLM untuk run ini habis';

            throw new LlmUnavailableException("LLM dilewati: {$this->unavailableReason}");
        }
    }

    public function markUnavailable(string $reason): void
    {
        $this->unavailableReason = $reason;
    }

    /**
     * Seconds since the epoch from the application clock, so tests can travel in time.
     */
    private static function now(): float
    {
        return CarbonImmutable::now()->getPreciseTimestamp(3) / 1000;
    }
}
