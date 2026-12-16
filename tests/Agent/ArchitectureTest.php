<?php

declare(strict_types=1);

namespace Tests\Agent;

use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Guardrails (PRD 0.4, 10.3): agent code must not reference ground truth, decisions, approvals or the
 * audit log, and the domain layer must not depend on Agent or Approval (PRD 6).
 */
final class ArchitectureTest extends TestCase
{
    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function boundaries(): array
    {
        return [
            'agent does not touch evaluation labels, decisions, approvals or audit' => ['app/Agent', [
                'App\Models\GroundTruth',
                'App\Models\Decision',
                'App\Models\Approval',
                'App\Models\AuditLogEntry',
                'App\Approval\AuditLog',
                'App\Approval\DecisionGate',
                'App\Approval\ApprovalRecorder',
                'ground_truth',
                'audit_log',
            ]],
            'domain does not depend on agent or approval' => ['app/Domain', ['App\Agent\\', 'App\Approval\\']],
        ];
    }

    /**
     * @param  list<string>  $forbidden
     */
    #[DataProvider('boundaries')]
    public function test_boundary(string $directory, array $forbidden): void
    {
        $violations = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory)));

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            foreach ($forbidden as $needle) {
                if (preg_match('/'.preg_quote($needle, '/').'(?![A-Za-z])/', $source) === 1) {
                    $violations[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname())." → {$needle}";
                }
            }
        }

        $this->assertSame([], $violations);
    }
}
