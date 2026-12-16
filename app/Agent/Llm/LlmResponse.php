<?php

declare(strict_types=1);

namespace App\Agent\Llm;

use JsonException;

/**
 * Raw LLM output. Callers must validate any decoded JSON against a schema before using it (PRD 10.7).
 */
final readonly class LlmResponse
{
    public function __construct(
        public string $content,
        public string $model,
        public int $latencyMs = 0,
    ) {}

    /**
     * Decodes the content as a JSON object, or returns null when it is not one.
     *
     * @return array<string, mixed>|null
     */
    public function json(): ?array
    {
        try {
            $decoded = json_decode($this->content, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($decoded) && ! array_is_list($decoded) ? $decoded : null;
    }
}
