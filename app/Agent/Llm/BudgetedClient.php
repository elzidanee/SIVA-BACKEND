<?php

declare(strict_types=1);

namespace App\Agent\Llm;

/**
 * Applies the LlmBudget to every LLM call: refuses calls when the budget is spent and opens the
 * circuit after the first unavailable answer.
 */
final class BudgetedClient implements LlmClient
{
    public function __construct(
        private readonly LlmClient $inner,
        private readonly LlmBudget $budget,
    ) {}

    public function generate(array $messages, array $options = []): LlmResponse
    {
        $this->budget->assertAvailable();

        try {
            return $this->inner->generate($messages, $options);
        } catch (LlmUnavailableException $exception) {
            $this->budget->markUnavailable('LLM tidak tersedia ('.mb_substr($exception->getMessage(), 0, 200).')');

            throw $exception;
        }
    }
}
