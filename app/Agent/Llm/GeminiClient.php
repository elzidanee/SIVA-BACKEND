<?php

declare(strict_types=1);

namespace App\Agent\Llm;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Live Gemini client (D-032): one `generateContent` call over Laravel's HTTP client, JSON output,
 * temperature 0. Timeout LLM_TIMEOUT_SECONDS, at most two retries with backoff; after a quota or
 * key error the backup key is tried. Never used in tests (PRD 18).
 */
final class GeminiClient implements LlmClient
{
    public const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    private const MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly ?string $apiKey,
        private readonly ?string $backupKey,
        private readonly string $model,
        private readonly int $timeoutSeconds,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('siva.llm.gemini.api_key'),
            config('siva.llm.gemini.api_key_backup'),
            (string) config('siva.llm.gemini.model'),
            (int) config('siva.llm.timeout_seconds'),
        );
    }

    public function model(): string
    {
        return $this->model;
    }

    public function generate(array $messages, array $options = []): LlmResponse
    {
        if (blank($this->apiKey) || blank($this->model)) {
            throw new LlmUnavailableException('GEMINI_API_KEY atau GEMINI_MODEL belum diisi.');
        }

        $body = $this->body($messages);
        $useBackup = false;
        $lastError = 'tidak diketahui';

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            if ($attempt > 1) {
                Sleep::for(500 * 2 ** ($attempt - 2))->milliseconds();
            }

            $startedAt = hrtime(true);

            try {
                $response = Http::withHeaders(['x-goog-api-key' => (string) ($useBackup ? $this->backupKey : $this->apiKey)])
                    ->acceptJson()
                    ->timeout((int) ($options['timeout'] ?? $this->timeoutSeconds))
                    ->post(sprintf(self::ENDPOINT, $this->model), $body);
            } catch (ConnectionException $exception) {
                $lastError = 'koneksi/timeout: '.$exception->getMessage();

                continue;
            }

            if ($response->successful()) {
                return new LlmResponse($this->text($response), $this->model, (int) round((hrtime(true) - $startedAt) / 1_000_000));
            }

            $lastError = "HTTP {$response->status()}";

            if (in_array($response->status(), [401, 403, 429], true) && filled($this->backupKey)) {
                $useBackup = true;
            } elseif ($response->clientError() && $response->status() !== 429) {
                break;
            }
        }

        throw new LlmUnavailableException("Gemini tidak dapat dihubungi ({$lastError}).");
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @return array<string, mixed>
     */
    private function body(array $messages): array
    {
        $system = [];
        $contents = [];

        foreach ($messages as $message) {
            if ($message['role'] === 'system') {
                $system[] = ['text' => $message['content']];

                continue;
            }

            $contents[] = ['role' => $message['role'] === 'model' ? 'model' : 'user', 'parts' => [['text' => $message['content']]]];
        }

        return array_filter([
            'systemInstruction' => $system === [] ? null : ['parts' => $system],
            'contents' => $contents,
            'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => 0],
        ]);
    }

    private function text(Response $response): string
    {
        $parts = $response->json('candidates.0.content.parts') ?? [];

        return implode('', array_map(
            fn (array $part): string => ($part['thought'] ?? false) ? '' : (string) ($part['text'] ?? ''),
            is_array($parts) ? $parts : [],
        ));
    }
}
