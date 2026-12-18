<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Approval\AuditLog;
use App\Models\Claim;
use App\Support\DemoResetter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Restores the demo to its seeded state (PRD 16.6): only with ALLOW_DEMO_RESET=true. Accounts,
 * tokens and the recorded LLM answers in llm_cache are kept, so a replayed demo gives the same
 * agent output (see DemoResetter).
 *
 * --if-empty seeds a database that has no claims yet, e.g. on the first start of a hosted
 * container; it never removes data, so it does not need ALLOW_DEMO_RESET.
 */
#[Signature('demo:reset {--force : Jalankan tanpa konfirmasi} {--if-empty : Isi data hanya bila belum ada klaim (tidak butuh ALLOW_DEMO_RESET)}')]
#[Description('Kosongkan dan isi ulang data demo secara deterministik (butuh ALLOW_DEMO_RESET=true).')]
final class DemoReset extends Command
{
    public function handle(DemoResetter $resetter, AuditLog $auditLog): int
    {
        if ($this->option('if-empty')) {
            if (Schema::hasTable('claims') && Claim::query()->exists()) {
                $this->components->info('Data demo sudah ada; pengisian dilewati.');

                return self::SUCCESS;
            }

            return $this->runReset($resetter, $auditLog);
        }

        if (! (bool) config('siva.demo.allow_reset')) {
            $this->components->error('demo:reset dinonaktifkan. Set ALLOW_DEMO_RESET=true untuk mengizinkannya.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Semua data demo akan dihapus dan diisi ulang. Lanjutkan?', true)) {
            return self::FAILURE;
        }

        return $this->runReset($resetter, $auditLog);
    }

    private function runReset(DemoResetter $resetter, AuditLog $auditLog): int
    {
        $result = $resetter->reset();
        $auditLog->append('demo.reset', 'system', null, 'system', null, $result);

        $this->components->info(sprintf(
            'Demo direset: %d klaim, %d jawaban LLM tersimpan dipertahankan. Checksum data: %s',
            $result['claims'],
            $result['kept_llm_answers'],
            $result['checksum'],
        ));
        $this->line('Akun dan token login tetap berlaku. Run agen awal sudah masuk antrean; jalankan `php artisan queue:work` untuk memprosesnya.');

        return self::SUCCESS;
    }
}
