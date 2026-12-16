<?php

declare(strict_types=1);

namespace App\Agent\Memo;

use App\Agent\Llm\LlmClient;
use App\Enums\DecisionAction;
use App\Models\AgentRun;
use App\Models\Claim;
use App\Models\Finding;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Writes the review memo (PRD 10.8): the LLM drafts it from code-computed data only, the
 * MemoValidator checks it, one retry gets the problems back, and after a second failure (or without
 * an LLM) the deterministic template is used.
 */
final class MemoComposer
{
    public const SYSTEM_PROMPT = <<<'PROMPT'
        Anda menulis memo tinjauan klaim rawat inap (data sintetis) dalam Markdown berbahasa Indonesia.
        Gunakan tepat empat judul tebal berurutan: **Ringkasan**, **Temuan**, **Usulan**, **Batasan**.
        Di bagian Temuan, tulis satu butir per temuan dan akhiri setiap butir dengan rujukan [F-<id>].
        Gunakan HANYA angka dan tanggal yang ada di data, salin persis; jangan menghitung atau membulatkan.
        Bagian Usulan menyebut suggested_action dari data (release atau hold) dan bahwa keputusan akhir
        dibuat verifikator. Jangan menyebut aksi lain. Bagian Batasan menjelaskan bahwa aturan dan tarif
        adalah simulasi dan memo bukan penilaian medis.
        Gunakan istilah "indikasi ketidakwajaran" atau "perlu ditinjau"; jangan menuduh.
        Kembalikan HANYA JSON {"body_md": "<memo markdown>"}.
        PROMPT;

    public function __construct(
        private readonly LlmClient $llm,
        private readonly MemoValidator $validator,
        private readonly TemplateMemoWriter $template,
    ) {}

    /**
     * @param  Collection<int, Finding>  $findings
     * @return array{body_md: string, source: 'llm'|'template'}
     */
    public function compose(Claim $claim, Collection $findings, DecisionAction $suggestedAction, AgentRun $run): array
    {
        $messages = [
            ['role' => 'system', 'content' => self::SYSTEM_PROMPT],
            ['role' => 'user', 'content' => "Data (JSON):\n".json_encode($this->data($claim, $findings, $suggestedAction), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        ];

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $response = $this->llm->generate($messages, ['purpose' => 'draft_review_memo', 'run_id' => $run->id]);
            } catch (Throwable) {
                break;
            }

            $body = trim((string) ($response->json()['body_md'] ?? ''));
            $problems = $body === '' ? ['memo kosong atau bukan JSON {"body_md"}'] : $this->validator->validate($body, $claim, $findings, $suggestedAction);

            if ($problems === []) {
                return ['body_md' => $body, 'source' => 'llm'];
            }

            $messages[] = ['role' => 'model', 'content' => mb_substr($response->content, 0, 4000)];
            $messages[] = ['role' => 'user', 'content' => 'Memo belum valid: '.implode('; ', array_slice($problems, 0, 10)).'. Perbaiki dan kembalikan hanya JSON {"body_md"}.'];
        }

        return ['body_md' => $this->template->write($claim, $findings, $suggestedAction), 'source' => 'template'];
    }

    /**
     * @param  Collection<int, Finding>  $findings
     * @return array<string, mixed>
     */
    private function data(Claim $claim, Collection $findings, DecisionAction $suggestedAction): array
    {
        return [
            'claim' => [
                'claim_no' => $claim->claim_no,
                'dx_code' => $claim->dx_code,
                'room_class' => $claim->room_class,
                'admission_date' => $claim->admission_date->toDateString(),
                'discharge_date' => $claim->discharge_date->toDateString(),
                'total_amount' => $claim->total_amount,
                'score' => $claim->score,
                'lane' => $claim->lane?->value,
            ],
            'suggested_action' => $suggestedAction->value,
            'findings' => $findings->map(fn (Finding $finding): array => [
                'id' => $finding->id,
                'rule_code' => $finding->rule_code,
                'severity' => $finding->severity,
                'explanation' => $finding->explanation,
                'values' => $finding->evidence['values'] ?? [],
            ])->values()->all(),
        ];
    }
}
