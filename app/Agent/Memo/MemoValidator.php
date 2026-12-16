<?php

declare(strict_types=1);

namespace App\Agent\Memo;

use App\Domain\Claims\LengthOfStay;
use App\Enums\DecisionAction;
use App\Models\Claim;
use App\Models\Finding;
use Illuminate\Support\Collection;

/**
 * Checks an LLM memo before it is stored (PRD 10.8):
 *  - the four sections are present;
 *  - every [F-id] belongs to this claim and version, and every finding is cited;
 *  - every number and date matches a value of the claim or the findings' evidence (after
 *    normalising Indonesian and English number formats);
 *  - the proposal section states the action computed by code;
 *  - no forbidden word.
 */
final class MemoValidator
{
    public const SECTIONS = ['**Ringkasan**', '**Temuan**', '**Usulan**', '**Batasan**'];

    /**
     * @param  Collection<int, Finding>  $findings  current findings of the claim
     * @return list<string> problems; empty when the memo is valid
     */
    public function validate(string $body, Claim $claim, Collection $findings, DecisionAction $suggestedAction): array
    {
        $problems = [];

        foreach (self::SECTIONS as $section) {
            if (! str_contains($body, $section)) {
                $problems[] = "bagian {$section} tidak ada";
            }
        }

        preg_match_all('/\[F-(\d+)\]/', $body, $matches);
        $cited = array_map('intval', $matches[1]);
        $findingIds = $findings->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        foreach (array_diff($cited, $findingIds) as $unknown) {
            $problems[] = "rujukan [F-{$unknown}] bukan temuan klaim dan versi ini";
        }

        foreach (array_diff($findingIds, $cited) as $missing) {
            $problems[] = "temuan [F-{$missing}] tidak dirujuk";
        }

        [$allowedNumbers, $allowedDates] = $this->allowedValues($claim, $findings);
        // Codes are not numbers: [F-12], CL-0017, DX007, IT010, PR001, R04, K2.
        $text = preg_replace(['/\[F-\d+\]/', '/\b[A-Z]{1,3}-?[A-Z]*\d+[A-Z0-9]*\b/'], ' ', $body) ?? $body;

        preg_match_all('/\b\d{4}-\d{2}-\d{2}\b/', $text, $dates);

        foreach (array_unique($dates[0]) as $date) {
            if (! in_array($date, $allowedDates, true)) {
                $problems[] = "tanggal {$date} tidak ada di bukti";
            }
        }

        $text = preg_replace('/\b\d{4}-\d{2}-\d{2}\b/', ' ', $text) ?? $text;
        preg_match_all('/\d+(?:[.,]\d+)*/', $text, $numbers);

        foreach (array_unique($numbers[0]) as $token) {
            $number = self::normalizeNumber($token);

            if ($number === null || ! isset($allowedNumbers[$number])) {
                $problems[] = "angka {$token} tidak ada di bukti";
            }
        }

        $proposal = $this->section($body, '**Usulan**');
        $otherActions = array_diff(array_map(fn (DecisionAction $action): string => $action->value, DecisionAction::cases()), [$suggestedAction->value]);

        if (! str_contains(mb_strtolower($proposal), $suggestedAction->value)) {
            $problems[] = "bagian Usulan tidak menyebut {$suggestedAction->value}";
        }

        foreach ($otherActions as $other) {
            if (preg_match('/\b'.$other.'\b/i', $proposal) === 1) {
                $problems[] = "bagian Usulan menyebut aksi {$other}";
            }
        }

        foreach (ForbiddenWords::find($body) as $word) {
            $problems[] = "kata terlarang: {$word}";
        }

        return $problems;
    }

    /**
     * Canonical decimal form of a number written as 12.069.200,00 / 12,069,200.00 / 1,35 / 1.35,
     * without trailing zeros; null when the token is not a well-formed number.
     */
    public static function normalizeNumber(string $token): ?string
    {
        $plain = match (true) {
            preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $token) === 1 => str_replace(['.', ','], ['', '.'], $token),
            preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $token) === 1 => str_replace(',', '', $token),
            preg_match('/^\d+,\d+$/', $token) === 1 => str_replace(',', '.', $token),
            preg_match('/^\d+(\.\d+)?$/', $token) === 1 => $token,
            default => null,
        };

        if ($plain === null) {
            return null;
        }

        $plain = ltrim($plain, '0');
        $plain = str_contains($plain, '.') ? rtrim(rtrim($plain, '0'), '.') : $plain;

        return $plain === '' || str_starts_with($plain, '.') ? '0'.$plain : $plain;
    }

    /**
     * @param  Collection<int, Finding>  $findings
     * @return array{0: array<string, true>, 1: list<string>}
     */
    private function allowedValues(Claim $claim, Collection $findings): array
    {
        $scalars = [
            $claim->total_amount, $claim->score, $claim->version, $claim->priority_score, $findings->count(),
            LengthOfStay::days($claim), $claim->admission_date->toDateString(), $claim->discharge_date->toDateString(),
        ];

        foreach ($findings as $finding) {
            array_push($scalars, $finding->severity, $finding->score);
            $evidence = $finding->evidence;
            array_walk_recursive($evidence, function (mixed $value) use (&$scalars): void {
                $scalars[] = $value;
            });

            preg_match_all('/\d+(?:[.,]\d+)*/', preg_replace('/\b\d{4}-\d{2}-\d{2}\b/', ' ', $finding->explanation) ?? '', $explained);
            array_push($scalars, ...$explained[0]);
            preg_match_all('/\b\d{4}-\d{2}-\d{2}\b/', $finding->explanation, $explainedDates);
            array_push($scalars, ...$explainedDates[0]);
        }

        $numbers = [];
        $dates = [];

        foreach ($scalars as $value) {
            if (! is_scalar($value) || is_bool($value)) {
                continue;
            }

            $string = (string) $value;

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $string) === 1) {
                $dates[] = $string;

                continue;
            }

            $number = self::normalizeNumber($string);

            if ($number !== null) {
                $numbers[$number] = true;
            }
        }

        return [$numbers, array_values(array_unique($dates))];
    }

    private function section(string $body, string $heading): string
    {
        $start = strpos($body, $heading);

        if ($start === false) {
            return '';
        }

        $rest = substr($body, $start + strlen($heading));
        $end = PHP_INT_MAX;

        foreach (self::SECTIONS as $other) {
            $position = strpos($rest, $other);

            if ($position !== false) {
                $end = min($end, $position);
            }
        }

        return $end === PHP_INT_MAX ? $rest : substr($rest, 0, $end);
    }
}
