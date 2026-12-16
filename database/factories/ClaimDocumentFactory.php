<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DocStatus;
use App\Enums\DocType;
use App\Models\Claim;
use App\Models\ClaimDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClaimDocument>
 */
final class ClaimDocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'claim_id' => Claim::factory(),
            'type' => DocType::ResumeMedis,
            'status' => DocStatus::Required,
            'content_text' => null,
            'received_at' => null,
        ];
    }
}
