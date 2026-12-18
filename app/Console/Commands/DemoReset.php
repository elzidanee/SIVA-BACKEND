<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\SeedChecksum;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Restores the demo to its seeded state (PRD 16.6): only with ALLOW_DEMO_RESET=true. The recorded
 * LLM answers in llm_cache are kept, so a replayed demo gives the same agent output.
 */
#[Signature('demo:reset {--force : Jalankan tanpa konfirmasi}')]
#[Description('Kosongkan dan isi ulang data demo secara deterministik (butuh ALLOW_DEMO_RESET=true).')]
final class DemoReset extends Command
{
    /** Tables whose triggers refuse UPDATE and DELETE; they are emptied with TRUNCATE first. */
    private const PROTECTED_TABLES = ['decisions', 'audit_log'];

    public function handle(SeedChecksum $checksum): int
    {
        if (! (bool) config('siva.demo.allow_reset')) {
            $this->components->error('demo:reset dinonaktifkan. Set ALLOW_DEMO_RESET=true untuk mengizinkannya.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Semua data demo akan dihapus dan diisi ulang. Lanjutkan?', true)) {
            return self::FAILURE;
        }

        $cachedAnswers = Schema::hasTable('llm_cache') ? DB::table('llm_cache')->get()->map(fn (object $row): array => (array) $row)->all() : [];

        foreach (self::PROTECTED_TABLES as $table) {
            if (Schema::hasTable($table)) {
                DB::statement("TRUNCATE TABLE {$table} RESTART IDENTITY CASCADE");
            }
        }

        $this->call('migrate:fresh', ['--seed' => true, '--force' => true]);

        foreach (array_chunk($cachedAnswers, 200) as $chunk) {
            DB::table('llm_cache')->insert($chunk);
        }

        $result = $checksum->compute();

        $this->components->info(sprintf(
            'Demo direset: %d klaim, %d jawaban LLM tersimpan dipertahankan. Checksum data: %s',
            $result['tables']['claims']['rows'],
            count($cachedAnswers),
            $result['checksum'],
        ));
        $this->line('Run agen awal sudah masuk antrean; jalankan `php artisan queue:work` untuk memprosesnya.');

        return self::SUCCESS;
    }
}
