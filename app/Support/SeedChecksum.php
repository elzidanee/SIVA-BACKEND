<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Checksum of the seeded data (PRD 16.1, 18): two seeds with the same SEED must give the same value.
 * Row timestamps written at insert time and the time-dependent priority_score are left out.
 */
final class SeedChecksum
{
    /** @var list<string> */
    public const TABLES = [
        'providers', 'members', 'ref_diagnoses', 'ref_procedures', 'ref_items', 'ref_tariffs',
        'ref_dx_procedure', 'ref_dx_item', 'rule_packs', 'rules', 'claims', 'claim_lines',
        'claim_documents', 'findings', 'ground_truth',
    ];

    /** @var list<string> */
    private const VOLATILE_COLUMNS = ['created_at', 'updated_at', 'priority_score'];

    /**
     * @return array{checksum: string, tables: array<string, array{rows: int, hash: string}>}
     */
    public function compute(): array
    {
        $tables = [];

        foreach (self::TABLES as $table) {
            $columns = array_values(array_diff(Schema::getColumnListing($table), self::VOLATILE_COLUMNS));
            sort($columns);

            $rows = DB::table($table)->select($columns);

            foreach (in_array('id', $columns, true) ? ['id'] : $columns as $column) {
                $rows->orderBy($column);
            }

            $data = $rows->get()->map(fn (object $row): array => (array) $row)->all();

            $tables[$table] = ['rows' => count($data), 'hash' => hash('sha256', (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))];
        }

        return [
            'checksum' => hash('sha256', implode('|', array_map(fn (string $table, array $entry): string => $table.':'.$entry['hash'], array_keys($tables), $tables))),
            'tables' => $tables,
        ];
    }
}
