<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ClaimStatus;
use App\Enums\Lane;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ClaimIndexRequest extends FormRequest
{
    public const SORTS = ['priority', 'claim_no', 'created_at', 'total_amount'];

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
            'lane' => ['nullable', Rule::enum(Lane::class)],
            'status' => ['nullable', Rule::enum(ClaimStatus::class)],
            'q' => ['nullable', 'string', 'max:50'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
