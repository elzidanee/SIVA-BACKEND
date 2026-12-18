<?php

declare(strict_types=1);

namespace Database\Seeders;

use InvalidArgumentException;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Seeded randomness for the synthetic data (PRD 16.1). Unlike Faker, which draws from PHP's
 * global Mt19937 engine, this keeps its own engine: code that happens to draw from the global
 * engine in between (a destructor run by the garbage collector, a library) cannot shift the
 * sequence, so two seeds with the same SEED always produce identical data.
 */
final class SeededRandom
{
    private readonly Randomizer $randomizer;

    public function __construct(int $seed)
    {
        $this->randomizer = new Randomizer(new Mt19937($seed));
    }

    public function numberBetween(int $min, int $max): int
    {
        return $this->randomizer->getInt($min, $max);
    }

    public function boolean(): bool
    {
        return $this->randomizer->getInt(0, 1) === 1;
    }

    /**
     * @template T
     *
     * @param  array<array-key, T>  $elements
     * @return T
     */
    public function randomElement(array $elements): mixed
    {
        return $elements[$this->randomizer->pickArrayKeys($elements, 1)[0]];
    }

    /**
     * Distinct elements, in their original order.
     *
     * @template T
     *
     * @param  array<array-key, T>  $elements
     * @return list<T>
     */
    public function randomElements(array $elements, int $count): array
    {
        if ($count === 0) {
            return [];
        }

        if ($count > count($elements)) {
            throw new InvalidArgumentException("Tidak bisa memilih {$count} dari ".count($elements).' elemen.');
        }

        return array_map(fn (int|string $key): mixed => $elements[$key], $this->randomizer->pickArrayKeys($elements, $count));
    }
}
