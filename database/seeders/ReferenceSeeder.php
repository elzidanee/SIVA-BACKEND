<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\LineCategory;
use App\Models\Member;
use App\Models\Provider;
use App\Models\RefDiagnosis;
use App\Models\RefDxItem;
use App\Models\RefDxProcedure;
use App\Models\RefItem;
use App\Models\RefProcedure;
use App\Models\RefTariff;
use Faker\Factory as FakerFactory;
use Faker\Generator;
use Illuminate\Database\Seeder;

/**
 * Deterministic, fictitious master and reference data (PRD 16.1): 6 providers, 120 members,
 * 30 diagnoses, 40 procedures, 80 items, tariffs for room classes K1–K3, and allowed
 * diagnosis–procedure and diagnosis–item pairs. Names are generic and not real codes.
 */
final class ReferenceSeeder extends Seeder
{
    public const ROOM_CLASSES = ['K1' => '1.50', 'K2' => '1.00', 'K3' => '0.70'];

    /** Item code ranges by category. */
    public const ITEM_RANGES = [
        'kamar' => [1, 3],
        'obat' => [4, 40],
        'penunjang' => [41, 70],
        'lain' => [71, 80],
    ];

    /** Median price ranges (Rupiah, class K2) by category. */
    private const PRICE_RANGES = [
        'kamar' => [200_000, 450_000],
        'obat' => [15_000, 150_000],
        'penunjang' => [80_000, 600_000],
        'lain' => [30_000, 150_000],
        'tindakan' => [300_000, 1_500_000],
    ];

    private const PROVIDERS = [
        ['RS-A', 'A'], ['RS-B', 'B'], ['RS-C', 'B'], ['RS-D', 'C'], ['RS-E', 'C'], ['RS-F', 'D'],
    ];

    public function run(): void
    {
        $faker = FakerFactory::create();
        $faker->seed((int) config('siva.seed'));

        $this->seedProviders();
        $this->seedMembers($faker);
        $this->seedDiagnoses($faker);
        $this->seedProcedures($faker);
        $this->seedItems();
        $this->seedTariffs($faker);
        $this->seedAllowedPairs($faker);
    }

    public static function itemCode(int $number): string
    {
        return sprintf('IT%03d', $number);
    }

    public static function itemCategory(int $number): string
    {
        foreach (self::ITEM_RANGES as $category => [$from, $to]) {
            if ($number >= $from && $number <= $to) {
                return $category;
            }
        }

        return 'lain';
    }

    private function seedProviders(): void
    {
        foreach (self::PROVIDERS as [$code, $class]) {
            Provider::query()->create([
                'code' => $code,
                'name' => 'RS Simulasi '.substr($code, 3),
                'class' => $class,
            ]);
        }
    }

    private function seedMembers(Generator $faker): void
    {
        for ($number = 1; $number <= 120; $number++) {
            Member::query()->create([
                'pseudo_id' => sprintf('MBR-%04d', $number),
                'birth_year' => $faker->numberBetween(1950, 2015),
                'sex' => $faker->randomElement(['L', 'P']),
            ]);
        }
    }

    private function seedDiagnoses(Generator $faker): void
    {
        for ($number = 1; $number <= 30; $number++) {
            $losMin = $faker->numberBetween(1, 3);

            RefDiagnosis::query()->create([
                'code' => sprintf('DX%03d', $number),
                'name' => sprintf('Diagnosis Simulasi %02d', $number),
                'los_min' => $losMin,
                'los_max' => $losMin + $faker->numberBetween(2, 6),
            ]);
        }
    }

    private function seedProcedures(Generator $faker): void
    {
        for ($number = 1; $number <= 40; $number++) {
            RefProcedure::query()->create([
                'code' => sprintf('PR%03d', $number),
                'name' => sprintf('Prosedur Simulasi %02d', $number),
                'category' => $faker->randomElement(['minor', 'mayor', 'diagnostik']),
            ]);
        }
    }

    private function seedItems(): void
    {
        for ($number = 1; $number <= 80; $number++) {
            $category = self::itemCategory($number);

            RefItem::query()->create([
                'code' => self::itemCode($number),
                'name' => sprintf('Item %s Simulasi %02d', ucfirst($category), $number),
                'category' => $category,
            ]);
        }
    }

    private function seedTariffs(Generator $faker): void
    {
        $codes = [];

        for ($number = 1; $number <= 80; $number++) {
            $codes[self::itemCode($number)] = self::itemCategory($number);
        }

        for ($number = 1; $number <= 40; $number++) {
            $codes[sprintf('PR%03d', $number)] = LineCategory::Tindakan->value;
        }

        foreach ($codes as $code => $category) {
            [$min, $max] = self::PRICE_RANGES[$category];
            $baseMedian = $faker->numberBetween($min, $max);

            foreach (self::ROOM_CLASSES as $roomClass => $factor) {
                $median = $this->roundToThousand((int) bcmul((string) $baseMedian, $factor, 0));

                RefTariff::query()->insert([
                    'item_code' => $code,
                    'room_class' => $roomClass,
                    'median' => $median.'.00',
                    'max_ref' => $this->roundToThousand((int) bcmul((string) $median, '1.30', 0)).'.00',
                ]);
            }
        }
    }

    private function seedAllowedPairs(Generator $faker): void
    {
        $procedures = array_map(fn (int $number): string => sprintf('PR%03d', $number), range(1, 40));
        $medicines = array_map(self::itemCode(...), range(...self::ITEM_RANGES['obat']));
        $examinations = array_map(self::itemCode(...), range(...self::ITEM_RANGES['penunjang']));

        for ($number = 1; $number <= 30; $number++) {
            $dxCode = sprintf('DX%03d', $number);

            foreach ($faker->randomElements($procedures, $faker->numberBetween(3, 5)) as $procedureCode) {
                RefDxProcedure::query()->insert(['dx_code' => $dxCode, 'procedure_code' => $procedureCode]);
            }

            $items = [
                ...$faker->randomElements($medicines, $faker->numberBetween(6, 9)),
                ...$faker->randomElements($examinations, $faker->numberBetween(2, 3)),
            ];

            foreach ($items as $itemCode) {
                RefDxItem::query()->insert(['dx_code' => $dxCode, 'item_code' => $itemCode]);
            }
        }
    }

    private function roundToThousand(int $amount): int
    {
        return (int) (round($amount / 1000) * 1000);
    }
}
