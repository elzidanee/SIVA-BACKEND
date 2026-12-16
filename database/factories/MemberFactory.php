<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Pseudonymous synthetic members only: no names or real identities.
 *
 * @extends Factory<Member>
 */
final class MemberFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pseudo_id' => 'MBR-'.fake()->unique()->numerify('#####'),
            'birth_year' => fake()->numberBetween(1940, 2020),
            'sex' => fake()->optional()->randomElement(['L', 'P']),
        ];
    }
}
