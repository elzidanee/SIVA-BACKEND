<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictitious providers only.
 *
 * @extends Factory<Provider>
 */
final class ProviderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => 'RS-'.fake()->unique()->bothify('??##'),
            'name' => 'RS Fiktif '.fake()->unique()->numerify('###'),
            'class' => fake()->randomElement(['A', 'B', 'C', 'D']),
        ];
    }
}
