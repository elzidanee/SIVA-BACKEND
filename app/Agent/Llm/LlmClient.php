<?php

declare(strict_types=1);

namespace App\Agent\Llm;

/**
 * The only gateway to an LLM (PRD 5 dan 10.2). Implementations: GeminiClient (live),
 * ReplayClient (llm_cache, P1) and FakeClient (tests).
 */
interface LlmClient
{
    /**
     * @param  list<array{role: 'system'|'user'|'model', content: string}>  $messages
     * @param  array{schema?: array<string, mixed>, timeout?: int}  $options
     */
    public function generate(array $messages, array $options = []): LlmResponse;
}
