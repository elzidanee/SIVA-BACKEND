<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\LineCategory;
use App\Models\Claim;
use App\Models\ClaimLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClaimLine>
 */
final class ClaimLineFactory extends Factory
{
    public function definition(): array
    {
        $qty = fake()->numberBetween(1, 3);
        $unitPrice = fake()->numberBetween(50_000, 1_500_000);

        return [
            'claim_id' => Claim::factory(),
            'item_code' => 'IT'.fake()->numerify('0##'),
            'category' => LineCategory::Obat,
            'description' => 'Item fiktif',
            'qty' => $qty,
            'unit_price' => number_format($unitPrice, 2, '.', ''),
            'amount' => number_format($unitPrice * $qty, 2, '.', ''),
            'performed_at' => null,
        ];
    }
}
