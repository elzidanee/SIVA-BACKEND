<?php

declare(strict_types=1);

namespace Tests\Agent;

use App\Agent\Llm\BudgetedClient;
use App\Agent\Llm\FakeClient;
use App\Agent\Llm\LlmClient;
use RuntimeException;
use Tests\TestCase;

final class FakeClientTest extends TestCase
{
    public function test_fake_mode_binds_the_fake_client_behind_the_budget(): void
    {
        $client = $this->app->make(LlmClient::class);

        $this->assertInstanceOf(BudgetedClient::class, $client);
        $this->assertInstanceOf(FakeClient::class, (fn (): LlmClient => $this->inner)->call($client));
    }

    public function test_it_returns_queued_responses_in_order_and_records_calls(): void
    {
        $client = (new FakeClient)->push(['tool' => 'run_rules', 'args' => []], 'bukan json');

        $first = $client->generate([['role' => 'user', 'content' => 'langkah berikutnya?']], ['timeout' => 5]);
        $second = $client->generate([['role' => 'user', 'content' => 'lagi']]);

        $this->assertSame(['tool' => 'run_rules', 'args' => []], $first->json());
        $this->assertNull($second->json());
        $this->assertSame('fake', $first->model);
        $this->assertCount(2, $client->calls());
        $this->assertSame(['timeout' => 5], $client->calls()[0]['options']);
        $this->assertSame(0, $client->remaining());
    }

    public function test_it_throws_queued_exceptions_and_fails_when_empty(): void
    {
        $client = (new FakeClient)->push(new RuntimeException('timeout'));

        try {
            $client->generate([]);
            $this->fail('Exception yang diantrekan seharusnya dilempar.');
        } catch (RuntimeException $exception) {
            $this->assertSame('timeout', $exception->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $client->generate([]);
    }
}
