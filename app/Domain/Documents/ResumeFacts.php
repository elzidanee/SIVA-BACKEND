<?php

declare(strict_types=1);

namespace App\Domain\Documents;

/**
 * Deterministic reader for the synthetic medical resume template (PRD 16.4). Used when the LLM
 * extraction fails or is not available. It reads data only; instructions in the text are ignored.
 */
final class ResumeFacts
{
    public const NOTES_MAX_LENGTH = 300;

    /**
     * @return array{admission_date: string|null, discharge_date: string|null, diagnosis_code: string|null, procedures: list<string>, notes: string}
     */
    public static function parse(string $text): array
    {
        $field = function (string $label) use ($text): ?string {
            if (preg_match('/^'.preg_quote($label, '/').'\s*:\s*(.+)$/mi', $text, $match) !== 1) {
                return null;
            }

            return trim($match[1]);
        };

        $date = fn (?string $value): ?string => $value !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
        $diagnosis = $field('Kode diagnosis');
        $procedures = preg_split('/\s*,\s*/', (string) $field('Prosedur'), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return [
            'admission_date' => $date($field('Tanggal masuk')),
            'discharge_date' => $date($field('Tanggal keluar')),
            'diagnosis_code' => $diagnosis !== null && preg_match('/^[A-Z]{2}\d{3}$/', $diagnosis) === 1 ? $diagnosis : null,
            'procedures' => array_values(array_filter($procedures, fn (string $code): bool => preg_match('/^[A-Z]{2}\d{3}$/', $code) === 1)),
            'notes' => mb_substr((string) $field('Catatan'), 0, self::NOTES_MAX_LENGTH),
        ];
    }
}
