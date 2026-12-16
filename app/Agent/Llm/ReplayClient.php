<?php

declare(strict_types=1);

namespace App\Agent\Llm;

use App\Models\LlmCacheEntry;

/**
 * Replay mode (PRD 10.9): answers only from `llm_cache`. A prompt never recorded is a miss, and the
 * caller falls back to its deterministic path.
 */
final class ReplayClient implements LlmClient
{
    public function __construct(private readonly string $model) {}

    public function generate(array $messages, array $options = []): LlmResponse
    {
        $entry = LlmCacheEntry::query()->find(LlmCacheKey::for($this->model, $messages));

        if ($entry === null) {
            throw new LlmUnavailableException('Respons untuk prompt ini belum ada di llm_cache.');
        }

        return new LlmResponse((string) $entry->response['content'], (string) $entry->response['model']);
    }
}
