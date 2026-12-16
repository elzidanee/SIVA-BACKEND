<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Approval\AuditLog;
use App\Domain\Evaluation\Evaluator;
use App\Domain\Rules\RuleEngine;
use App\Jobs\ComputeEvaluation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('eval:run')]
#[Description('Hitung precision, recall dan F1 aturan terhadap ground truth sintetis lalu simpan di eval_runs.')]
final class EvalRun extends Command
{
    public function handle(Evaluator $evaluator, RuleEngine $rules, AuditLog $auditLog): int
    {
        $run = (new ComputeEvaluation)->compute($evaluator, $rules, $auditLog);
        $metrics = $run->metrics;

        $rows = [['KESELURUHAN', ...$this->cells($metrics['overall'])]];

        foreach ($metrics['per_rule'] as $code => $confusion) {
            $rows[] = [$code, ...$this->cells($confusion)];
        }

        $this->table(['Aturan', 'TP', 'FP', 'FN', 'TN', 'Precision', 'Recall', 'F1'], $rows);
        $this->line("Anomali yang jatuh di lane A: {$metrics['missed_in_lane_a']}");
        $this->line('Tool calling success rate: '.($metrics['agent']['tool_call_success_rate'] ?? '-').', rata-rata durasi run: '.($metrics['agent']['avg_duration_ms'] ?? '-').' ms');
        $this->components->info("Evaluasi #{$run->id} tersimpan. {$metrics['note']}");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, int|string|null>  $confusion
     * @return list<int|string>
     */
    private function cells(array $confusion): array
    {
        return [
            $confusion['tp'], $confusion['fp'], $confusion['fn'], $confusion['tn'],
            $confusion['precision'] ?? '-', $confusion['recall'] ?? '-', $confusion['f1'] ?? '-',
        ];
    }
}
