<?php

declare(strict_types=1);

namespace App\Agent\Llm;

use Closure;
use RuntimeException;
use Throwable;

/**
 * Scripted LLM for tests: returns queued responses in order and records every call.
 * Never calls a real API (PRD 18).
 */
final class FakeClient implements LlmClient
{
    /** @var list<string|Throwable|Closure> */
    private array $queue = [];

    /** @var array<string, list<string|Throwable|Closure>> responses reserved for one `purpose` option */
    private array $queuesByPurpose = [];

    /** @var list<array{messages: list<array{role: string, content: string}>, options: array<string, mixed>}> */
    private array $calls = [];

    /**
     * Queues responses. Arrays are encoded as JSON; a Throwable is thrown when its turn comes; a
     * Closure is called then (e.g. to let time pass) and returns the text.
     *
     * @param  string|array<mixed>|Throwable|Closure(): string  ...$responses
     */
    public function push(string|array|Throwable|Closure ...$responses): self
    {
        foreach ($responses as $response) {
            $this->queue[] = is_array($response)
                ? json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : $response;
        }

        return $this;
    }

    /**
     * Queues responses for calls whose `purpose` option matches (plan, draft_review_memo,
     * extract_from_document, clarification_message); they are served before the shared queue.
     *
     * @param  string|array<mixed>|Throwable|Closure(): string  ...$responses
     */
    public function pushFor(string $purpose, string|array|Throwable|Closure ...$responses): self
    {
        foreach ($responses as $response) {
            $this->queuesByPurpose[$purpose][] = is_array($response)
                ? json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : $response;
        }

        return $this;
    }

    public function generate(array $messages, array $options = []): LlmResponse
    {
        $this->calls[] = ['messages' => $messages, 'options' => $options];

        $purpose = (string) ($options['purpose'] ?? '');
        $next = ($this->queuesByPurpose[$purpose] ?? []) !== []
            ? array_shift($this->queuesByPurpose[$purpose])
            : array_shift($this->queue);

        if ($next === null) {
            throw new RuntimeException('FakeClient: tidak ada respons tersisa di antrean.');
        }

        if ($next instanceof Throwable) {
            throw $next;
        }

        if ($next instanceof Closure) {
            $next = (string) $next();
        }

        return new LlmResponse($next, 'fake');
    }

    /**
     * @return list<array{messages: list<array{role: string, content: string}>, options: array<string, mixed>}>
     */
    public function calls(): array
    {
        return $this->calls;
    }

    public function remaining(): int
    {
        return count($this->queue) + array_sum(array_map('count', $this->queuesByPurpose));
    }
}
