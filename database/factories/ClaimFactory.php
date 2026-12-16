<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\Member;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Claim>
 */
final class ClaimFactory extends Factory
{
    public function definition(): array
    {
        $admission = fake()->dateTimeBetween('2026-09-01', '2026-12-01');
        $discharge = (clone $admission)->modify('+'.fake()->numberBetween(1, 7).' days');

        return [
            'claim_no' => 'CL-T'.fake()->unique()->numerify('#####'),
            'member_id' => Member::factory(),
            'provider_id' => Provider::factory(),
            'admission_date' => $admission->format('Y-m-d'),
            'discharge_date' => $discharge->format('Y-m-d'),
            'dx_code' => 'DX'.fake()->numerify('0##'),
            'room_class' => fake()->randomElement(['K1', 'K2', 'K3']),
            'total_amount' => number_format(fake()->numberBetween(1_000_000, 15_000_000), 2, '.', ''),
            'status' => ClaimStatus::Imported,
        ];
    }

    public function locked(): static
    {
        return $this->state(fn (): array => [
            'status' => ClaimStatus::Held,
            'locked_at' => now(),
        ]);
    }
}
