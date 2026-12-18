<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Empties the demo data and seeds it again (PRD 17, D-045, D-049). Used by `demo:reset` and
 * POST /admin/demo/reset.
 *
 * Only demo data is emptied, with TRUNCATE ... RESTART IDENTITY so every id comes back the
 * same. Accounts and their tokens, recorded LLM answers, caches and the queue tables stay,
 * so an admin who asks for a reset stays signed in and the worker running it keeps its job.
 * Jobs still waiting in the queue point at the old data and are removed. Emptying and seeding
 * run in one transaction (D-049).
 */
final class DemoResetter
{
    /**
     * Tables that are not demo data.
     */
    public const KEEP_TABLES = [
        'migrations',
        'users',
        'personal_access_tokens',
        'password_reset_tokens',
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'llm_cache',
    ];

    public function __construct(private readonly SeedChecksum $checksum) {}

    /**
     * @return array{claims: int, kept_llm_answers: int, checksum: string}
     */
    public function reset(): array
    {
        Artisan::call('migrate', ['--force' => true]);

        // One transaction: requests and the worker see either the old data or the new, never a
        // half-seeded state, and jobs queued by the seeders become visible only after the
        // checksum is taken, so a running worker cannot change the data before it is hashed.
        return DB::transaction(function (): array {
            $demoTables = collect(Schema::getTables(schema: 'public'))
                ->pluck('name')
                ->diff(self::KEEP_TABLES)
                ->sort()
                ->map(fn (string $table): string => '"'.$table.'"')
                ->implode(', ');

            // decisions and audit_log refuse DELETE by trigger; TRUNCATE is the way to empty them.
            DB::statement("TRUNCATE TABLE {$demoTables} RESTART IDENTITY CASCADE");
            DB::table('jobs')->delete();

            Artisan::call('db:seed', ['--force' => true]);

            $result = $this->checksum->compute();

            return [
                'claims' => $result['tables']['claims']['rows'],
                'kept_llm_answers' => DB::table('llm_cache')->count(),
                'checksum' => $result['checksum'],
            ];
        });
    }
}
