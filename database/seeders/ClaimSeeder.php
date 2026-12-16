<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Claims\ClaimImporter;
use App\Enums\DocStatus;
use App\Enums\DocType;
use App\Enums\LineCategory;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\GroundTruth;
use App\Models\Member;
use App\Models\Provider;
use App\Models\RefDiagnosis;
use App\Models\RefDxItem;
use App\Models\RefDxProcedure;
use App\Models\RefItem;
use App\Models\RefProcedure;
use App\Models\RefTariff;
use Carbon\CarbonImmutable;
use Faker\Factory as FakerFactory;
use Faker\Generator;
use Illuminate\Database\Seeder;

/**
 * 300 synthetic inpatient claims CL-0001..CL-0300 (PRD 16.1), deterministic for a given SEED,
 * with injected anomalies recorded in `ground_truth` (PRD 16.2).
 *
 * Clean claims are built to trigger no rule: prices stay within ±15% of the median and never
 * above max_ref, codes and pairs come from the reference tables, each item appears once, dates
 * stay inside the stay, and a member's claims are at least 33 days apart.
 *
 * M1 injects R01, R04 and R09; the other rules and the demo fixtures (PRD 16.3) follow in M2.
 */
final class ClaimSeeder extends Seeder
{
    public const CLAIM_COUNT = 300;

    /** Claim numbers reserved for the fixed demo fixtures of PRD 16.3. */
    public const RESERVED_FIXTURES = [17, 42, 43, 63, 71, 99, 120];

    private const FIRST_ADMISSION = '2026-09-01';

    private const MEMBER_WINDOW_DAYS = 46;

    private const MAX_LOS = 9;

    private const R04_RATIOS = ['1.60', '2.40', '3.20', '1.35'];

    private Generator $faker;

    /** @var array{diagnoses: array<string, array{0: int, 1: int}>, procedures: array<string, list<string>>, medicines: array<string, list<string>>, examinations: array<string, list<string>>, tariffs: array<string, array{median: int, max_ref: int}>, names: array<string, string>, others: list<string>, providers: list<int>, members: list<int>} */
    private array $ref;

    public function __construct(private readonly ClaimImporter $importer) {}

    public function run(): void
    {
        $this->faker = FakerFactory::create();
        $this->faker->seed((int) config('siva.seed') + 1);
        $this->ref = $this->loadReference();

        $plan = $this->planAnomalies();
        $specs = [];

        for ($index = 0; $index < self::CLAIM_COUNT; $index++) {
            $specs[$index] = $this->cleanSpec($index);
        }

        foreach ($plan['R01'] as [$original, $duplicate, $dayOffset]) {
            $specs[$duplicate] = $this->duplicateSpec($specs[$original], $specs[$duplicate]['claim']['claim_no'], $dayOffset);
        }

        foreach ($plan['R04'] as $position => $index) {
            $specs[$index] = $this->overpricedSpec($specs[$index], self::R04_RATIOS[$position % count(self::R04_RATIOS)]);
        }

        $labels = [];

        foreach ($plan['R01'] as [$original, $duplicate]) {
            $labels[$original][] = 'R01';
            $labels[$duplicate][] = 'R01';
        }

        foreach ($plan['R04'] as $index) {
            $labels[$index][] = 'R04';
        }

        foreach ($plan['R09'] as $index) {
            $labels[$index][] = 'R09';
        }

        foreach ($specs as $index => $spec) {
            $claim = $this->importer->import($spec['claim'], $spec['lines']);
            $missingResume = in_array($index, $plan['R09'], true);
            $this->receiveDocuments($claim, $spec, $missingResume);

            if (isset($labels[$index])) {
                GroundTruth::query()->create(['claim_id' => $claim->id, 'anomaly_types' => array_values(array_unique($labels[$index]))]);
            }
        }
    }

    /**
     * @return array{R01: list<array{0: int, 1: int, 2: int}>, R04: list<int>, R09: list<int>}
     */
    private function planAnomalies(): array
    {
        $reserved = array_map(fn (int $number): int => $number - 1, self::RESERVED_FIXTURES);
        $eligible = array_values(array_diff(range(0, self::CLAIM_COUNT - 1), $reserved));
        $picked = $this->faker->randomElements($eligible, 11);

        $pairs = [];

        foreach ([[0, 1, 0], [2, 3, 1]] as [$first, $second, $dayOffset]) {
            $pair = [$picked[$first], $picked[$second]];
            sort($pair);
            $pairs[] = [$pair[0], $pair[1], $dayOffset];
        }

        return [
            'R01' => $pairs,
            'R04' => array_slice($picked, 4, 4),
            'R09' => array_slice($picked, 8, 3),
        ];
    }

    /**
     * @return array{claim: array<string, mixed>, lines: list<array<string, mixed>>, los: int}
     */
    private function cleanSpec(int $index): array
    {
        $dxCode = $this->faker->randomElement(array_keys($this->ref['diagnoses']));
        [$losMin, $losMax] = $this->ref['diagnoses'][$dxCode];
        $roomClass = $this->faker->randomElement(array_keys(ReferenceSeeder::ROOM_CLASSES));
        $los = $this->faker->numberBetween($losMin, min($losMax, self::MAX_LOS));

        $window = intdiv($index, count($this->ref['members']));
        $admission = CarbonImmutable::parse(self::FIRST_ADMISSION, 'UTC')
            ->addDays($window * self::MEMBER_WINDOW_DAYS + $this->faker->numberBetween(0, 4));

        $lines = [$this->line('IT001', LineCategory::Kamar, $roomClass, max($los, 1), $admission)];

        foreach ($this->faker->randomElements($this->ref['procedures'][$dxCode], $this->faker->numberBetween(1, 2)) as $code) {
            $lines[] = $this->line($code, LineCategory::Tindakan, $roomClass, 1, $this->dayInStay($admission, $los));
        }

        $medicines = $this->ref['medicines'][$dxCode];

        foreach ($this->faker->randomElements($medicines, min(count($medicines), $this->faker->numberBetween(4, 8))) as $code) {
            $lines[] = $this->line($code, LineCategory::Obat, $roomClass, $this->faker->numberBetween(1, 3), $this->dayInStay($admission, $los));
        }

        $examinations = $this->ref['examinations'][$dxCode];

        foreach ($this->faker->randomElements($examinations, $this->faker->numberBetween(0, min(3, count($examinations)))) as $code) {
            $lines[] = $this->line($code, LineCategory::Penunjang, $roomClass, 1, $this->dayInStay($admission, $los));
        }

        if ($this->faker->boolean()) {
            $lines[] = $this->line($this->faker->randomElement($this->ref['others']), LineCategory::Lain, $roomClass, 1, $this->dayInStay($admission, $los));
        }

        return [
            'claim' => [
                'claim_no' => sprintf('CL-%04d', $index + 1),
                'member_id' => $this->ref['members'][$index % count($this->ref['members'])],
                'provider_id' => $this->faker->randomElement($this->ref['providers']),
                'admission_date' => $admission->toDateString(),
                'discharge_date' => $admission->addDays($los)->toDateString(),
                'dx_code' => $dxCode,
                'room_class' => $roomClass,
                'created_at' => CarbonImmutable::parse('2026-12-15 00:00:00', 'UTC')->addMinutes($index),
            ],
            'lines' => $lines,
            'los' => $los,
        ];
    }

    /**
     * R01: a copy of another claim with the same member, provider and diagnosis, admitted on the same
     * day or one day later, with one line slightly cheaper so the totals differ by well under 1%.
     *
     * @param  array{claim: array<string, mixed>, lines: list<array<string, mixed>>, los: int}  $original
     * @return array{claim: array<string, mixed>, lines: list<array<string, mixed>>, los: int}
     */
    private function duplicateSpec(array $original, string $claimNo, int $dayOffset): array
    {
        $spec = $original;
        $shift = fn (string $date): string => CarbonImmutable::parse($date, 'UTC')->addDays($dayOffset)->toDateString();

        $spec['claim']['claim_no'] = $claimNo;
        $spec['claim']['admission_date'] = $shift($original['claim']['admission_date']);
        $spec['claim']['discharge_date'] = $shift($original['claim']['discharge_date']);
        $spec['claim']['created_at'] = $original['claim']['created_at']->addMinutes(self::CLAIM_COUNT);

        foreach ($spec['lines'] as $position => $line) {
            $spec['lines'][$position]['performed_at'] = $line['performed_at']->addDays($dayOffset);
        }

        $total = array_sum(array_map(fn (array $line): int => (int) $line['unit_price'] * $line['qty'], $spec['lines']));
        $reduction = (int) (round($total * 0.003 / 100) * 100);

        foreach ($spec['lines'] as $position => $line) {
            if ($line['qty'] === 1 && (int) $line['unit_price'] > $reduction * 2) {
                $spec['lines'][$position]['unit_price'] = ((int) $line['unit_price'] - $reduction).'.00';
                break;
            }
        }

        return $spec;
    }

    /**
     * R04: one medicine or procedure line priced at `ratio` × max_ref.
     *
     * @param  array{claim: array<string, mixed>, lines: list<array<string, mixed>>, los: int}  $spec
     * @return array{claim: array<string, mixed>, lines: list<array<string, mixed>>, los: int}
     */
    private function overpricedSpec(array $spec, string $ratio): array
    {
        foreach ($spec['lines'] as $position => $line) {
            if (in_array($line['category'], [LineCategory::Obat, LineCategory::Tindakan], true)) {
                $maxRef = $this->ref['tariffs'][$line['item_code'].'|'.$spec['claim']['room_class']]['max_ref'];
                $price = (int) (ceil(((int) bcmul((string) $maxRef, $ratio, 0)) / 100) * 100);
                $spec['lines'][$position]['unit_price'] = $price.'.00';
                break;
            }
        }

        return $spec;
    }

    /**
     * @return array<string, mixed>
     */
    private function line(string $code, LineCategory $category, string $roomClass, int $qty, CarbonImmutable $performedAt): array
    {
        $tariff = $this->ref['tariffs']["{$code}|{$roomClass}"];
        $noisy = (int) (round($tariff['median'] * (1 + $this->faker->numberBetween(-150, 150) / 1000) / 100) * 100);

        return [
            'item_code' => $code,
            'category' => $category,
            'description' => $this->ref['names'][$code],
            'qty' => $qty,
            'unit_price' => min($noisy, $tariff['max_ref']).'.00',
            'performed_at' => $performedAt,
        ];
    }

    private function dayInStay(CarbonImmutable $admission, int $los): CarbonImmutable
    {
        return $admission->addDays($this->faker->numberBetween(0, $los))->setTime(9, 0);
    }

    /**
     * @param  array{claim: array<string, mixed>, lines: list<array<string, mixed>>, los: int}  $spec
     */
    private function receiveDocuments(Claim $claim, array $spec, bool $missingResume): void
    {
        $receivedAt = CarbonImmutable::parse($spec['claim']['discharge_date'], 'UTC')->addDay()->setTime(10, 0);
        $procedures = array_column(array_filter($spec['lines'], fn (array $line): bool => $line['category'] === LineCategory::Tindakan), 'item_code');

        foreach (ClaimDocument::query()->where('claim_id', $claim->id)->orderBy('id')->get() as $document) {
            if ($missingResume && $document->type === DocType::ResumeMedis) {
                continue;
            }

            $document->update([
                'status' => DocStatus::Received,
                'received_at' => $receivedAt,
                'content_text' => $document->type === DocType::ResumeMedis
                    ? $this->resumeText($spec, $procedures)
                    : "HASIL PEMERIKSAAN PENUNJANG (SINTETIS)\nNo klaim: {$spec['claim']['claim_no']}\nHasil: dalam batas simulasi.",
            ]);
        }
    }

    /**
     * @param  array{claim: array<string, mixed>, lines: list<array<string, mixed>>, los: int}  $spec
     * @param  list<string>  $procedures
     */
    private function resumeText(array $spec, array $procedures): string
    {
        return implode("\n", [
            'RESUME MEDIS (SINTETIS)',
            "No klaim: {$spec['claim']['claim_no']}",
            "Tanggal masuk: {$spec['claim']['admission_date']}",
            "Tanggal keluar: {$spec['claim']['discharge_date']}",
            "Kode diagnosis: {$spec['claim']['dx_code']}",
            'Prosedur: '.implode(', ', $procedures),
            'Catatan: pasien fiktif, kondisi stabil saat pulang.',
        ]);
    }

    /**
     * @return array{diagnoses: array<string, array{0: int, 1: int}>, procedures: array<string, list<string>>, medicines: array<string, list<string>>, examinations: array<string, list<string>>, tariffs: array<string, array{median: int, max_ref: int}>, names: array<string, string>, others: list<string>, providers: list<int>, members: list<int>}
     */
    private function loadReference(): array
    {
        $categories = RefItem::query()->pluck('category', 'code')->all();
        $medicines = [];
        $examinations = [];

        foreach (RefDxItem::query()->orderBy('dx_code')->orderBy('item_code')->get() as $pair) {
            if ($categories[$pair->item_code] === 'obat') {
                $medicines[$pair->dx_code][] = $pair->item_code;
            } else {
                $examinations[$pair->dx_code][] = $pair->item_code;
            }
        }

        $procedures = [];

        foreach (RefDxProcedure::query()->orderBy('dx_code')->orderBy('procedure_code')->get() as $pair) {
            $procedures[$pair->dx_code][] = $pair->procedure_code;
        }

        $tariffs = [];

        foreach (RefTariff::query()->orderBy('item_code')->orderBy('room_class')->get() as $tariff) {
            $tariffs["{$tariff->item_code}|{$tariff->room_class}"] = [
                'median' => (int) $tariff->median,
                'max_ref' => (int) $tariff->max_ref,
            ];
        }

        return [
            'diagnoses' => RefDiagnosis::query()->orderBy('code')->get()
                ->mapWithKeys(fn (RefDiagnosis $dx): array => [$dx->code => [$dx->los_min, $dx->los_max]])->all(),
            'procedures' => $procedures,
            'medicines' => $medicines,
            'examinations' => $examinations,
            'tariffs' => $tariffs,
            'names' => [
                ...RefItem::query()->orderBy('code')->pluck('name', 'code')->all(),
                ...RefProcedure::query()->orderBy('code')->pluck('name', 'code')->all(),
            ],
            'others' => RefItem::query()->where('category', 'lain')->orderBy('code')->pluck('code')->all(),
            'providers' => Provider::query()->orderBy('id')->pluck('id')->all(),
            'members' => Member::query()->orderBy('id')->pluck('id')->all(),
        ];
    }
}
