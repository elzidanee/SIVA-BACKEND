<?php

declare(strict_types=1);

namespace App\Enums;

enum StepType: string
{
    case Plan = 'plan';
    case ToolCall = 'tool_call';
    case ToolResult = 'tool_result';
    case Llm = 'llm';
    case Note = 'note';
    case Fallback = 'fallback';
}
