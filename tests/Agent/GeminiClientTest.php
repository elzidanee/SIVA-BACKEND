<?php

declare(strict_types=1);

namespace Tests\Agent;

use App\Agent\Llm\GeminiClient;
use App\Agent\Llm\LlmUnavailableException;
use App\Agent\Llm\RecordingClient;
use App\Agent\Llm\ReplayClient;
use App\Models\LlmCacheEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * The live client against a faked HTTP layer (no real API call, PRD 18), and the live/replay cache.
 */
final class GeminiClientTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGES = [
        ['role' => 'system', 'content' => 'Kembalikan hanya JSON.'],
        ['role' => 'user', 'content' => 'Pilih tool.'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Sleep::fake();
    }

    public function test_it_sends_system_instruction_and_json_mode_and_reads_the_text(): void
    {
        Http::fake(['*' => Http::response($this->answer('{"tool":"calc_priority"}'))]);

        $response = $this->client()->generate(self::MESSAGES);

        $this->assertSame('{"tool":"calc_priority"}', $response->content);
        $this->assertSame('model-uji', $response->model);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('x-goog-api-key', 'kunci-utama')
            && str_contains($request->url(), 'models/model-uji:generateContent')
            && $request['systemInstruction']['parts'][0]['text'] === 'Kembalikan hanya JSON.'
            && $request['contents'] === [['role' => 'user', 'parts' => [['text' => 'Pilih tool.']]]]
            && $request['generationConfig']['responseMimeType'] === 'application/json');
    }

    public function test_it_retries_server_errors_with_backoff(): void
    {
        Http::fakeSequence()->push('', 503)->push('', 500)->push($this->answer('{}'));

        $this->assertSame('{}', $this->client()->generate(self::MESSAGES)->content);
        Http::assertSentCount(3);
        Sleep::assertSleptTimes(2);
    }

    public function test_a_quota_error_switches_to_the_backup_key(): void
    {
        Http::fakeSequence()->push('', 429)->push($this->answer('{}'));

        $this->client()->generate(self::MESSAGES);

        $keys = Http::recorded()->map(fn (array $pair): string => $pair[0]->header('x-goog-api-key')[0])->all();
        $this->assertSame(['kunci-utama', 'kunci-cadangan'], $keys);
    }

    public function test_it_gives_up_after_three_attempts(): void
    {
        Http::fake(['*' => Http::response('', 503)]);

        $this->expectException(LlmUnavailableException::class);

        try {
            $this->client()->generate(self::MESSAGES);
        } finally {
            Http::assertSentCount(3);
        }
    }

    public function test_it_refuses_to_call_without_a_key(): void
    {
        $this->expectException(LlmUnavailableException::class);

        (new GeminiClient(null, null, 'model-uji', 5))->generate(self::MESSAGES);
    }

    public function test_live_answers_are_recorded_and_replayed(): void
    {
        Http::fake(['*' => Http::response($this->answer('{"tool":"calc_priority"}'))]);

        (new RecordingClient($this->client()))->generate(self::MESSAGES, ['run_id' => 1]);

        $this->assertSame(1, LlmCacheEntry::query()->count());
        $replayed = (new ReplayClient('model-uji'))->generate(self::MESSAGES, ['run_id' => 2]);
        $this->assertSame('{"tool":"calc_priority"}', $replayed->content);

        $this->expectException(LlmUnavailableException::class);
        (new ReplayClient('model-uji'))->generate([['role' => 'user', 'content' => 'prompt lain']]);
    }

    private function client(): GeminiClient
    {
        return new GeminiClient('kunci-utama', 'kunci-cadangan', 'model-uji', 5);
    }

    /**
     * @return array<string, mixed>
     */
    private function answer(string $text): array
    {
        return ['candidates' => [['content' => ['parts' => [['text' => 'berpikir...', 'thought' => true], ['text' => $text]]]]]];
    }
}
