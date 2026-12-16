<?php

declare(strict_types=1);

namespace App\Agent\Llm;

use RuntimeException;

/**
 * The LLM could not answer: timeout, provider error after retries, missing key, or a replay miss.
 * Callers fall back to their deterministic path (PRD 10.4, 10.8, 10.9).
 */
final class LlmUnavailableException extends RuntimeException {}
