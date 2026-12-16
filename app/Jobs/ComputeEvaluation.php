<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Approval\AuditLog;
use App\Domain\Evaluation\Evaluator;
use App\Domain\Rules\RuleEngine;
use App\Models\EvalRun;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Computes evaluation metrics, stores them in eval_runs and audits evaluation.completed (PRD 15, 16.5).
 */
final class ComputeEvaluation implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly ?int $requestedById = null) {}

    public function handle(Evaluator $evaluator, RuleEngine $rules, AuditLog $auditLog): void
    {
        $this->compute($evaluator, $rules, $auditLog);
    }

    public function compute(Evaluator $evaluator, RuleEngine $rules, AuditLog $auditLog): EvalRun
    {
        $run = EvalRun::query()->create([
            'rule_pack_version' => $rules->activePack()->version,
            'metrics' => $evaluator->evaluate(),
        ]);

        $overall = $run->metrics['overall'];

        $auditLog->append(
            'evaluation.completed',
            $this->requestedById === null ? 'system' : 'user',
            $this->requestedById,
            'eval_run',
            $run->id,
            ['precision' => $overall['precision'], 'recall' => $overall['recall'], 'f1' => $overall['f1']],
        );

        return $run;
    }
}
