<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class BatchReleaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Without `claim_ids` the batch takes every eligible lane A claim.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'claim_ids' => ['sometimes', 'array', 'min:1', 'max:500'],
            'claim_ids.*' => ['integer', 'distinct', 'min:1'],
        ];
    }
}
