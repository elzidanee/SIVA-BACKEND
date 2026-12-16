<?php

declare(strict_types=1);

namespace App\Agent\Tools\Contracts;

use App\Agent\Tools\ToolContext;

/**
 * An agent tool (PRD 10.2). Inputs and outputs are validated against their JSON schemas.
 * Risk R0 tools only read or compute; R2 tools only create proposals.
 */
interface Tool
{
    public function name(): string;

    /**
     * 'R0' or 'R2'.
     */
    public function risk(): string;

    /**
     * @return array<string, mixed>
     */
    public function inputSchema(): array;

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(): array;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function execute(array $input, ToolContext $ctx): array;
}
