<?php

declare(strict_types=1);

namespace App\Agent\Planner;

use App\Agent\Llm\LlmClient;
use App\Agent\Llm\LlmUnavailableException;
use App\Agent\Orchestrator\RunState;
use App\Agent\Orchestrator\StepLogger;
use App\Agent\Tools\ToolRegistry;
use App\Agent\Validators\ToolInputValidator;
use App\Enums\StepType;
use Throwable;

/**
 * LLM planner (PRD 10.4). The model sees a state summary (finding IDs and codes, steps done, allowed
 * tools, remaining budget; no document text, no personal data) and must answer only
 * {"tool","args","reason"}. The answer is checked against the allowlist, the tool's input schema
 * and the run state; an invalid answer gets one repair request. When it is still invalid, or the
 * LLM is unavailable, the turn falls back to the RulePlanner and a `fallback` step is logged. After
 * the LLM is found unavailable, the rest of the run uses the RulePlanner without calling it again.
 */
final class LlmPlanner implements Planner
{
    public const SYSTEM_PROMPT = <<<'PROMPT'
        Anda adalah perencana langkah untuk agen pra-pemeriksaan klaim rawat inap. Semua data sintetis.
        Tugas Anda HANYA memilih SATU tool berikutnya dari daftar tool yang diizinkan.
        Anda tidak menghitung skor, nominal, tarif, atau keputusan; semua itu dihitung kode.
        Anda tidak pernah mengusulkan penolakan klaim dan tidak pernah memutuskan klaim.
        Pedoman urutan:
        1. Bila ada pending_document_ids, ekstrak dokumen itu, lalu jalankan run_rules.
        2. Temuan R04: lookup_tariff untuk item yang ditandai. Temuan R05/R06: peer_benchmark.
           Temuan R01/R03/R11: detect_duplicate_episode. Masing-masing cukup sekali per run.
        3. Temuan R09 dan clarification_allowed true: request_clarification untuk dokumen yang kurang.
        4. Terakhir: calc_priority, lalu draft_review_memo, lalu propose_decision.
        Jangan mengulang tool dengan argumen yang sama pada versi klaim yang sama.
        Kembalikan HANYA JSON: {"tool": "<nama tool>", "args": {...}, "reason": "<alasan singkat bahasa Indonesia>"}.
        PROMPT;

    public const REPAIR_PROMPT = 'Jawaban sebelumnya tidak dapat dipakai (%s). Kembalikan hanya JSON sesuai skema {"tool","args","reason"} dengan tool dari daftar yang diizinkan.';

    private const REASON_MAX_LENGTH = 300;

    /** @var array<int, true> runs for which the LLM was found unavailable */
    private array $unavailableRuns = [];

    public function __construct(
        private readonly LlmClient $llm,
        private readonly ToolRegistry $tools,
        private readonly ToolInputValidator $validator,
        private readonly RulePlanner $fallback,
        private readonly StepLogger $steps,
    ) {}

    public function name(): string
    {
        return 'llm';
    }

    public function next(RunState $state): PlannedStep
    {
        if (isset($this->unavailableRuns[$state->run->id])) {
            return $this->fallBack($state, 'llm_unavailable');
        }

        $messages = [
            ['role' => 'system', 'content' => self::SYSTEM_PROMPT."\n\nTool yang diizinkan:\n".$this->catalogue()],
            ['role' => 'user', 'content' => "Keadaan saat ini (JSON):\n".json_encode($state->summary(array_keys($this->tools->all())), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        ];

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $startedAt = hrtime(true);

            try {
                $response = $this->llm->generate($messages, ['purpose' => 'plan', 'run_id' => $state->run->id]);
            } catch (LlmUnavailableException $exception) {
                $this->logLlm($state, $attempt, ['error' => $exception->getMessage()], 'error', $startedAt);
                $this->unavailableRuns[$state->run->id] = true;

                return $this->fallBack($state, 'llm_unavailable');
            } catch (Throwable $exception) {
                $this->logLlm($state, $attempt, ['error' => $exception->getMessage()], 'error', $startedAt);

                return $this->fallBack($state, 'llm_error');
            }

            [$step, $problem] = $this->interpret($response->json(), $state);
            $this->logLlm($state, $attempt, $step === null
                ? ['problem' => $problem, 'raw' => mb_substr($response->content, 0, 500)]
                : ['tool' => $step->tool, 'args' => $step->args, 'reason' => $step->reason], $step === null ? 'invalid' : 'ok', $startedAt);

            if ($step !== null) {
                return $step;
            }

            $messages[] = ['role' => 'model', 'content' => mb_substr($response->content, 0, 2000)];
            $messages[] = ['role' => 'user', 'content' => sprintf(self::REPAIR_PROMPT, $problem)];
        }

        return $this->fallBack($state, 'invalid_llm_output');
    }

    /**
     * @param  array<string, mixed>|null  $answer
     * @return array{0: PlannedStep|null, 1: string}
     */
    private function interpret(?array $answer, RunState $state): array
    {
        if ($answer === null || ! is_string($answer['tool'] ?? null) || ! is_array($answer['args'] ?? null)) {
            return [null, 'bukan JSON {"tool","args","reason"}'];
        }

        $toolName = $answer['tool'];

        if (! $this->tools->has($toolName)) {
            return [null, "tool '{$toolName}' tidak ada di allowlist"];
        }

        $args = $answer['args'];
        $errors = $this->validator->validate($args, $this->tools->get($toolName)->inputSchema());

        if ($errors !== []) {
            return [null, 'argumen tidak sesuai skema: '.implode('; ', $errors)];
        }

        $problem = $this->inadmissible($toolName, $args, $state);

        if ($problem !== null) {
            return [null, $problem];
        }

        $reason = mb_substr(is_string($answer['reason'] ?? null) ? $answer['reason'] : '', 0, self::REASON_MAX_LENGTH);

        return [new PlannedStep($toolName, $args, $reason), ''];
    }

    /**
     * Run-state checks the schema cannot express.
     *
     * @param  array<string, mixed>  $args
     */
    private function inadmissible(string $tool, array $args, RunState $state): ?string
    {
        if (array_key_exists('claim_id', $args) && $args['claim_id'] !== $state->claim->id) {
            return 'claim_id bukan klaim run ini';
        }

        foreach ($state->executedInRun as $call) {
            if ($call['tool'] === $tool && $call['args'] == $args && $state->hasExecuted($tool)) {
                return "{$tool} dengan argumen yang sama sudah dijalankan";
            }
        }

        $documentsPending = $state->pendingDocumentIds !== [] || ($state->documentsReceivedInRun && ! $state->hasExecuted('run_rules'));

        return match ($tool) {
            'extract_from_document' => in_array($args['document_id'] ?? null, $state->pendingDocumentIds, true) ? null : 'dokumen itu tidak menunggu ekstraksi',
            'request_clarification' => $state->finding('R09') !== null && $state->canRequestClarification() ? null : 'klarifikasi tidak diizinkan saat ini',
            'calc_priority', 'draft_review_memo' => $documentsPending ? 'dokumen baru belum diproses' : null,
            'propose_decision' => $documentsPending || ! $state->hasExecuted('draft_review_memo') ? 'memo untuk versi klaim ini belum ada' : null,
            default => null,
        };
    }

    private function fallBack(RunState $state, string $reason): PlannedStep
    {
        $step = $this->fallback->next($state);

        $this->steps->log($state->run, StepType::Fallback, null, ['reason' => $reason], [
            'planner' => $this->fallback->name(),
            'tool' => $step->tool,
            'args' => $step->args,
        ], 'ok', 0);

        return $step;
    }

    /**
     * @param  array<string, mixed>  $output
     */
    private function logLlm(RunState $state, int $attempt, array $output, string $status, int|float $startedAt): void
    {
        $this->steps->log($state->run, StepType::Llm, null, ['purpose' => 'plan', 'attempt' => $attempt], $output, $status, (int) round((hrtime(true) - $startedAt) / 1_000_000));
    }

    private function catalogue(): string
    {
        $lines = [];

        foreach ($this->tools->all() as $name => $tool) {
            $lines[] = "- {$name} (risiko {$tool->risk()}): masukan ".json_encode($tool->inputSchema(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return implode("\n", $lines);
    }
}
