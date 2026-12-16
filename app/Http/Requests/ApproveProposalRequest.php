<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ReasonCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Body of POST /proposals/{id}/approve (PRD 11.3). Kind-specific action rules are checked by
 * ProposalService, which knows the proposal kind.
 */
final class ApproveProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(['release', 'hold', 'reject', 'approve'])],
            'reason_code' => ['nullable', Rule::enum(ReasonCode::class)],
            'reason_text' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
