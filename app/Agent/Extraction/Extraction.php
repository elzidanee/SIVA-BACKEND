<?php

declare(strict_types=1);

namespace App\Agent\Extraction;

/**
 * Facts read from a document and where they came from: the LLM, or the deterministic parser.
 */
final readonly class Extraction
{
    /**
     * @param  array{admission_date: string|null, discharge_date: string|null, diagnosis_code: string|null, procedures: list<string>, notes: string}  $facts
     * @param  'llm'|'parser'  $source
     */
    public function __construct(
        public array $facts,
        public string $source,
    ) {}
}
