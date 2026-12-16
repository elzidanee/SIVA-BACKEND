<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Approval\AuditLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('audit:verify')]
#[Description('Verifikasi rantai hash audit_log')]
final class AuditVerify extends Command
{
    public function handle(AuditLog $auditLog): int
    {
        $result = $auditLog->verify();

        $this->line((string) json_encode($result));

        if ($result['valid']) {
            $this->components->info("Rantai audit valid ({$result['checked']} entri diperiksa).");

            return self::SUCCESS;
        }

        $this->components->error("Rantai audit rusak mulai seq {$result['first_bad_seq']}.");

        return self::FAILURE;
    }
}
