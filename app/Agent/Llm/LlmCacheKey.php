<?php

declare(strict_types=1);

namespace App\Agent\Llm;

use App\Support\CanonicalJson;

/**
 * Cache key of a prompt (PRD 10.9): sha256 of the canonical JSON of model and messages. Run IDs
 * and other bookkeeping options are left out so a replay finds the same answer.
 */
final class LlmCacheKey
{
    /**
     * @param  list<array{role: string, content: string}>  $messages
     */
    public static function for(string $model, array $messages): string
    {
        return CanonicalJson::hash(['model' => $model, 'messages' => $messages]);
    }
}
