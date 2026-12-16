<?php

declare(strict_types=1);

namespace App\Agent\Llm;

use App\Models\LlmCacheEntry;

/**
 * Live mode (PRD 10.9): asks the live client and stores every answer in `llm_cache`, so the same
 * prompts can later be replayed without the provider.
 */
final class RecordingClient implements LlmClient
{
    public function __construct(private readonly GeminiClient $live) {}

    public function generate(array $messages, array $options = []): LlmResponse
    {
        $response = $this->live->generate($messages, $options);

        LlmCacheEntry::query()->updateOrCreate(
            ['key_hash' => LlmCacheKey::for($this->live->model(), $messages)],
            ['response' => ['content' => $response->content, 'model' => $response->model]],
        );

        return $response;
    }
}
