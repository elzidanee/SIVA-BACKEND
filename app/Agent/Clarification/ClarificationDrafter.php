<?php

declare(strict_types=1);

namespace App\Agent\Clarification;

use App\Agent\Llm\LlmClient;
use App\Agent\Memo\ForbiddenWords;
use App\Enums\DocType;
use App\Models\AgentRun;
use App\Models\Claim;
use Throwable;

/**
 * Drafts the clarification message (PRD 10.1 c, 10.6): the LLM writes it from the claim number and
 * the missing document types only; a draft that is empty, too long, without the claim number, or
 * with a forbidden word is replaced by the template.
 */
final class ClarificationDrafter
{
    public const SYSTEM_PROMPT = <<<'PROMPT'
        Anda menulis draf pesan singkat dan sopan berbahasa Indonesia kepada tim casemix rumah sakit,
        meminta dokumen klaim rawat inap yang belum diterima. Data bersifat sintetis.
        Sebutkan nomor klaim dan dokumen yang diminta. Jangan menuduh, jangan menyebut kecurangan,
        jangan menyebut nominal atau skor. Maksimal 600 karakter.
        Kembalikan HANYA JSON {"message": "..."}.
        PROMPT;

    public function __construct(
        private readonly LlmClient $llm,
        private readonly ClarificationMessageWriter $template,
    ) {}

    /**
     * @param  list<DocType>  $docTypes
     */
    public function draft(Claim $claim, array $docTypes, AgentRun $run): string
    {
        $types = implode(', ', array_map(fn (DocType $type): string => $type->value, $docTypes));

        try {
            $response = $this->llm->generate([
                ['role' => 'system', 'content' => self::SYSTEM_PROMPT],
                ['role' => 'user', 'content' => "Nomor klaim: {$claim->claim_no}\nDokumen yang diminta: {$types}"],
            ], ['purpose' => 'clarification_message', 'run_id' => $run->id]);

            $message = trim((string) ($response->json()['message'] ?? ''));

            if ($message !== ''
                && mb_strlen($message) <= ClarificationMessageWriter::MAX_LENGTH
                && str_contains($message, $claim->claim_no)
                && ForbiddenWords::find($message) === []) {
                return $message;
            }
        } catch (Throwable) {
            // Fall through to the template.
        }

        return $this->template->template($claim, $docTypes);
    }
}
