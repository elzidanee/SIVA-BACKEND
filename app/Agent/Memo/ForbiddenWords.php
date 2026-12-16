<?php

declare(strict_types=1);

namespace App\Agent\Memo;

/**
 * Words that must never appear in system output (PRD 0, 10.8): the system speaks of
 * "indikasi ketidakwajaran" and "perlu ditinjau", never of fraud.
 */
final class ForbiddenWords
{
    public const WORDS = ['fraud', 'penipuan', 'korupsi'];

    /**
     * @return list<string> the forbidden words found, case-insensitively
     */
    public static function find(string $text): array
    {
        $lower = mb_strtolower($text);

        return array_values(array_filter(self::WORDS, fn (string $word): bool => str_contains($lower, $word)));
    }
}
