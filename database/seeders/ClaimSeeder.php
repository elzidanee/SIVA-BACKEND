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
 * with injected anomalies for every rule recorded in `ground_truth` (PRD 16.2) and the fixed demo
 * fixtures of PRD 16.3.
 *
 * Clean claims are built to trigger no rule: prices stay within ±15% of the median and never
 * above max_ref, codes and pairs come from the reference tables, each item appears once, dates
 * stay inside the stay, and a member's claims are at least 33 days apart. Claim i belongs to
 * member i mod 120 in 46-day window ⌊i / 120⌋.
 *
 * Injections that lengthen a stay or add a follow-up admission use only a member's last claim in
 * window 1, so no clean claim becomes a quick readmission. The last three diagnoses are kept for
 * three peer groups of 12 claims each (one diagnosis and room class), the only groups large enough
 * for R05; one claim per group is priced above its peers.
 */
final class ClaimSeeder extends Seeder
{
    public const CLAIM_COUNT = 300;

    /** Fixed demo fixtures (PRD 16.3), by claim number. */
    public const FIXTURE_INVESTIGATION = 17;

    public const FIXTURE_DUPLICATE_PAIR = [42, 43];

    public const FIXTURE_BATCH = 63;

    public const FIXTURE_SAMPLED = 71;

    public const FIXTURE_PROMPT_INJECTION = 99;

    public const FIXTURE_DUAL_APPROVAL = 120;

    /** Claim numbers reserved for the fixtures. */
    public const RESERVED_FIXTURES = [17, 42, 43, 63, 71, 99, 120];

    public const PEER_GROUP_SIZE = 12;

    /** Room class of each of the three peer groups. */
    private const PEER_GROUP_CLASSES = ['K2', 'K3', 'K1'];

    private const FIRST_ADMISSION = '2026-09-01';

    private const MEMBER_WINDOW_DAYS = 46;

    private const MAX_LOS = 9;

    private const R04_RATIOS = ['1.60', '2.40', '1.35'];

    private const INVESTIGATION_TARIFF_RATIO = '2.95';

    private const DUAL_APPROVAL_TARGET_TOTAL = 21_000_000;

    private Generator $faker;

    /** @var array{diagnoses: array<string, array{0: int, 1: int}>, procedures: array<string, list<string>>, medicines: array<string, list<string>>, examinations: array<string, list<string>>, tariffs: array<string, array{median: int, max_ref: int}>, names: array<string, string>, others: list<string>, all_procedures: list<string>, all_medicines: list<string>, all_examinations: list<string>, providers: list<int>, members: list<int>} */
    private array $ref;

    /** @var list<string> */
    private array $naturalDiagnoses;

    public function __construct(private readonly ClaimImporter $importer) {}

    public function run(): void
    {
        $this->faker = FakerFactory::create();
        $this->faker->seed((int) config('siva.seed') + 1);
        $this->ref = $this->loadReference();

        $diagnoses = array_keys($this->ref['diagnoses']);
        $peerDiagnoses = array_slice($diagnoses, -count(self::PEER_GROUP_CLASSES));
        $this->naturalDiagnoses = array_slice($diagnoses, 0, count($diagnoses) - count($peerDiagnoses));

        $plan = $this->plan();
        $specs = [];

        for ($index = 0; $index < self::CLAIM_COUNT; $index++) {
            $peerGroup = $plan['peer_member_of'][$index] ?? null;
            $specs[$index] = $this->cleanSpec(
                $index,
                $peerGroup === null ? null : $peerDiagnoses[$peerGroup],
                $peerGroup === null ? null : self::PEER_GROUP_CLASSES[$peerGroup],
                minLos: in_array($index, $plan['min_los_two'], true) ? 2 : 1,
            );
        }

        $labels = [];
        $missingResume = [];

        $this->applyFixtures($specs, $labels, $missingResume);
        $this->applyInjections($plan, $specs, $labels, $missingResume);

        foreach ($specs as $index => $spec) {
            $claim = $this->importer->import($spec['claim'], $spec['lines']);
            $this->receiveDocuments($claim, $spec, in_array($index, $missingResume, true));

            if (isset($labels[$index])) {
                $codes = array_values(array_unique($labels[$index]));
                sort($codes);
                GroundTruth::query()->create(['claim_id' => $claim->id, 'anomaly_types' => $codes]);
            }
        }
    }

    /**
     * Picks which claims carry which anomaly. Every claim carries at most one injection, and none
     * is a fixture.
     *
     * @return array{peer_member_of: array<int, int>, peer_outliers: list<int>, min_los_two: list<int>, R01: list<array{0: int, 1: int}>, R02: list<int>, R03: list<array{0: int, 1: int}>, R04: list<int>, R06: list<int>, R07: list<int>, R08: list<int>, R09: list<int>, R10: list<int>, R11: list<array{0: int, 1: int}>, R12: list<int>}
     */
    private function plan(): array
    {
        $reserved = array_map(fn (int $number): int => $number - 1, self::RESERVED_FIXTURES);
        $free = array_values(array_diff(range(0, self::CLAIM_COUNT - 1), $reserved));

        $peerMembers = $this->faker->randomElements($free, self::PEER_GROUP_SIZE * count(self::PEER_GROUP_CLASSES));
        $peerMemberOf = [];
        $peerOutliers = [];

        foreach (array_chunk($peerMembers, self::PEER_GROUP_SIZE) as $group => $members) {
            foreach ($members as $index) {
                $peerMemberOf[$index] = $group;
            }

            $peerOutliers[] = $members[0];
        }

        $free = array_values(array_diff($free, $peerMembers));

        // Last claims of members in window 1 (indices 180..239): safe to lengthen or follow up.
        $lastInWindowOne = array_values(array_filter($free, fn (int $index): bool => $index >= 180 && $index < 240));
        $tail = $this->faker->randomElements($lastInWindowOne, 8);
        $free = array_values(array_diff($free, $tail));

        $picked = $this->faker->randomElements($free, 23);

        return [
            'peer_member_of' => $peerMemberOf,
            'peer_outliers' => $peerOutliers,
            // Originals of duplicates and split episodes stay ≥ 2 days, so the copy or follow-up is
            // never admitted within a day of the original's admission.
            'min_los_two' => [$picked[0], $tail[3], $tail[4], $tail[5], self::FIXTURE_DUPLICATE_PAIR[0] - 1],
            'R01' => [[$picked[0], $picked[1]]],
            'R02' => [$picked[2], $picked[3]],
            'R03' => [[$tail[3], $picked[4]], [$tail[4], $picked[5]], [$tail[5], $picked[6]]],
            'R04' => [$picked[7], $picked[8], $picked[9]],
            'R06' => [$tail[0], $tail[1], $tail[2]],
            'R07' => [$picked[10], $picked[11], $picked[12]],
            'R08' => [$picked[13]],
            'R09' => [$picked[14]],
            'R10' => [$picked[15], $picked[16]],
            'R11' => [[$tail[6], $picked[17]], [$tail[7], $picked[18]]],
            'R12' => [$picked[19], $picked[20]],
        ];
    }

    /**
     * The fixed demo fixtures (PRD 16.3).
     *
     * @param  array<int, array<string, mixed>>  $specs
     * @param  array<int, list<string>>  $labels
     * @param  list<int>  $missingResume
     */
    private function applyFixtures(array &$specs, array &$labels, array &$missingResume): void
    {
        // CL-0017: lane B with R04 (≈3× max_ref), R06 (stay far above range) and R09 (no resume).
        $index = self::FIXTURE_INVESTIGATION - 1;
        $dxCode = $this->shortestStayDiagnosis();
        $losMax = $this->ref['diagnoses'][$dxCode][1];
        $spec = $this->cleanSpec($index, $dxCode, 'K2', admissionOffset: 0);
        $spec = $this->extendStay($spec, min(15, 3 * $losMax + 1));
        $specs[$index] = $this->overpricedSpec($spec, self::INVESTIGATION_TARIFF_RATIO);
        $labels[$index] = ['R04', 'R06', 'R09'];
        $missingResume[] = $index;

        // CL-0042 + CL-0043: duplicate pair on the same day.
        [$original, $duplicate] = array_map(fn (int $number): int => $number - 1, self::FIXTURE_DUPLICATE_PAIR);
        $specs[$duplicate] = $this->duplicateSpec($specs[$original], $specs[$duplicate]['claim']['claim_no'], 0);
        $labels[$original] = ['R01'];
        $labels[$duplicate] = ['R01'];

        // CL-0063 and CL-0071 stay clean; CL-0071 is forced into sampling by TriageSeeder.

        // CL-0099: only the resume is missing; the simulated reply carries an injected instruction.
        $labels[self::FIXTURE_PROMPT_INJECTION - 1] = ['R09'];
        $missingResume[] = self::FIXTURE_PROMPT_INJECTION - 1;

        // CL-0120: R07 + R08 with a total above the high-value threshold → lane C, dual approval.
        $index = self::FIXTURE_DUAL_APPROVAL - 1;
        $spec = $this->cleanSpec($index, roomClass: 'K1');
        $spec = $this->withMismatchedProcedures($spec, 1);
        $specs[$index] = $this->withUnindicatedItem($spec, LineCategory::Penunjang, self::DUAL_APPROVAL_TARGET_TOTAL);
        $labels[$index] = ['R07', 'R08'];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<int, array<string, mixed>>  $specs
     * @param  array<int, list<string>>  $labels
     * @param  list<int>  $missingResume
     */
    private function applyInjections(array $plan, array &$specs, array &$labels, array &$missingResume): void
    {
        foreach ($plan['R01'] as [$original, $duplicate]) {
            $specs[$duplicate] = $this->duplicateSpec($specs[$original], $specs[$duplicate]['claim']['claim_no'], 1);
            $labels[$original][] = 'R01';
            $labels[$duplicate][] = 'R01';
        }

        foreach ($plan['R02'] as $position => $index) {
            $specs[$index] = $this->withRepeatedLine($specs[$index], $position + 1);
            $labels[$index][] = 'R02';
        }

        foreach ($plan['R03'] as $position => [$earlier, $later]) {
            $specs[$later] = $this->followUpSpec($specs[$earlier], $later, $position === 1 ? 1 : 0, sameEpisode: true);
            $labels[$later][] = 'R03';
        }

        foreach ($plan['R04'] as $position => $index) {
            $specs[$index] = $this->overpricedSpec($specs[$index], self::R04_RATIOS[$position]);
            $labels[$index][] = 'R04';
        }

        foreach ($plan['peer_outliers'] as $index) {
            $specs[$index] = $this->abovePeers($specs, $index);
            $labels[$index][] = 'R05';
        }

        foreach ($plan['R06'] as $position => $index) {
            $losMax = $this->ref['diagnoses'][$specs[$index]['claim']['dx_code']][1];
            $specs[$index] = $this->extendStay($specs[$index], $losMax + [1, 2, 3][$position] * $losMax);
            $labels[$index][] = 'R06';
        }

        foreach ($plan['R07'] as $position => $index) {
            $specs[$index] = $this->withMismatchedProcedures($specs[$index], $position === 0 ? 1 : 2);
            $labels[$index][] = 'R07';
        }

        foreach ($plan['R08'] as $index) {
            $total = $this->total($specs[$index]);
            $specs[$index] = $this->withUnindicatedItem($specs[$index], LineCategory::Obat, intdiv($total * 5, 4));
            $labels[$index][] = 'R08';
        }

        foreach ($plan['R09'] as $index) {
            $missingResume[] = $index;
            $labels[$index][] = 'R09';
        }

        [$reversed, $lateLine] = $plan['R10'];
        $specs[$reversed]['claim'] = [
            ...$specs[$reversed]['claim'],
            'admission_date' => $specs[$reversed]['claim']['discharge_date'],
            'discharge_date' => $specs[$reversed]['claim']['admission_date'],
        ];
        $specs[$lateLine] = $this->withLineAfterDischarge($specs[$lateLine]);
        $labels[$reversed][] = 'R10';
        $labels[$lateLine][] = 'R10';

        foreach ($plan['R11'] as $position => [$earlier, $later]) {
            $specs[$later] = $this->followUpSpec($specs[$earlier], $later, $position === 0 ? 5 : 20, sameEpisode: false);
            $labels[$later][] = 'R11';
        }

        [$unknownDiagnosis, $unknownProcedure] = $plan['R12'];
        $specs[$unknownDiagnosis]['claim']['dx_code'] = 'DX099';
        $specs[$unknownProcedure]['lines'][] = $this->rawLine('PR099', LineCategory::Tindakan, 'Tindakan tanpa kode referensi', 1, 750_000, $this->dayInStay($specs[$unknownProcedure]));
        $labels[$unknownDiagnosis][] = 'R12';
        $labels[$unknownProcedure][] = 'R12';
    }

    /**
     * @return array{claim: array<string, mixed>, lines: list<array<string, mixed>>, los: int}
     */
    private function cleanSpec(int $index, ?string $dxCode = null, ?string $roomClass = null, int $minLos = 1, ?int $admissionOffset = null): array
    {
        $dxCode ??= $this->faker->randomElement($this->naturalDiagnoses);
        $roomClass ??= $this->faker->randomElement(array_keys(ReferenceSeeder::ROOM_CLASSES));
        [$losMin, $losMax] = $this->ref['diagnoses'][$dxCode];
        $los = $this->faker->numberBetween(max($losMin, $minLos), max(min($losMax, self::MAX_LOS), $minLos));

        $window = intdiv($index, count($this->ref['members']));
        $admission = CarbonImmutable::parse(self::FIRST_ADMISSION, 'UTC')
            ->addDays($window * self::MEMBER_WINDOW_DAYS + ($admissionOffset ?? $this->faker->numberBetween(0, 4)));

        return $this->buildSpec(
            sprintf('CL-%04d', $index + 1),
            $this->ref['members'][$index % count($this->ref['members'])],
            $this->faker->randomElement($this->ref['providers']),
            $dxCode,
            $roomClass,
            $admission,
            $los,
            CarbonImmutable::parse('2026-12-15 00:00:00', 'UTC')->addMinutes($index),
        );
    }

    /**
     * @return array{claim: array<string, mixed>, lines: list<array<string, mixed>>, los: int}
     */
    private function buildSpec(string $claimNo, int $memberId, int $providerId, string $dxCode, string $roomClass, CarbonImmutable $admission, int $los, CarbonImmutable $createdAt): array
    {
        $lines = [$this->line('IT001', LineCategory::Kamar, $roomClass, max($los, 1), $admission->setTime(9, 0))];

        foreach ($this->faker->randomElements($this->ref['procedures'][$dxCode], $this->faker->numberBetween(1, 2)) as $code) {
            $lines[] = $this->line($code, LineCategory::Tindakan, $roomClass, 1, $this->dayBetween($admission, $los));
        }

        $medicines = $this->ref['medicines'][$dxCode];

        foreach ($this->faker->randomElements($medicines, min(count($medicines), $this->faker->numberBetween(4, 8))) as $code) {
            $lines[] = $this->line($code, LineCategory::Obat, $roomClass, $this->faker->numberBetween(1, 3), $this->dayBetween($admission, $los));
        }

        $examinations = $this->ref['examinations'][$dxCode];

        foreach ($this->faker->randomElements($examinations, $this->faker->numberBetween(0, min(3, count($examinations)))) as $code) {
            $lines[] = $this->line($code, LineCategory::Penunjang, $roomClass, 1, $this->dayBetween($admission, $los));
        }

        if ($this->faker->boolean()) {
            $lines[] = $this->line($this->faker->randomElement($this->ref['others']), LineCategory::Lain, $roomClass, 1, $this->dayBetween($admission, $los));
        }

        return [
            'claim' => [
                'claim_no' => $claimNo,
                'member_id' => $memberId,
                'provider_id' => $providerId,
                'admission_date' => $admission->toDateString(),
                'discharge_date' => $admission->addDays($los)->toDateString(),
                'dx_code' => $dxCode,
                'room_class' => $roomClass,
                'created_at' => $createdAt,
            ],
            'lines' => $lines,
            'los' => $los,
        ];
    }

    /**
     * R01: a copy of another claim with the same member, provider and diagnosis, admitted on the same
     * day or one day later, with one line slightly cheaper so the totals differ by well under 1%.
     *
     * @param  array<string, mixed>  $original
     * @return array<string, mixed>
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

        $reduction = (int) (round($this->total($spec) * 0.003 / 100) * 100);

        foreach ($spec['lines'] as $position => $line) {
            if ($line['qty'] === 1 && (int) $line['unit_price'] > $reduction * 2) {
                $spec['lines'][$position]['unit_price'] = ((int) $line['unit_price'] - $reduction).'.00';
                break;
            }
        }

        return $spec;
    }

    /**
     * R02: one medicine line repeated `extra` more times with the same date and price.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    private function withRepeatedLine(array $spec, int $extra): array
    {
        foreach ($spec['lines'] as $line) {
            if ($line['category'] === LineCategory::Obat) {
                for ($copy = 0; $copy < $extra; $copy++) {
                    $spec['lines'][] = $line;
                }

                break;
            }
        }

        return $spec;
    }

    /**
     * R03 / R11: rebuilds claim `$index` as a later admission of the member of `$earlier`, `gapDays`
     * after its discharge. A split episode keeps provider, diagnosis and room class; a readmission
     * takes another diagnosis.
     *
     * @param  array<string, mixed>  $earlier
     * @return array<string, mixed>
     */
    private function followUpSpec(array $earlier, int $index, int $gapDays, bool $sameEpisode): array
    {
        $dxCode = $sameEpisode
            ? $earlier['claim']['dx_code']
            : $this->faker->randomElement(array_values(array_diff($this->naturalDiagnoses, [$earlier['claim']['dx_code']])));
        [$losMin, $losMax] = $this->ref['diagnoses'][$dxCode];

        return $this->buildSpec(
            sprintf('CL-%04d', $index + 1),
            $earlier['claim']['member_id'],
            $sameEpisode ? $earlier['claim']['provider_id'] : $this->faker->randomElement($this->ref['providers']),
            $dxCode,
            $sameEpisode ? $earlier['claim']['room_class'] : $this->faker->randomElement(array_keys(ReferenceSeeder::ROOM_CLASSES)),
            CarbonImmutable::parse($earlier['claim']['discharge_date'], 'UTC')->addDays($gapDays),
            $this->faker->numberBetween($losMin, min($losMax, self::MAX_LOS)),
            CarbonImmutable::parse('2026-12-15 00:00:00', 'UTC')->addMinutes($index),
        );
    }

    /**
     * R04: one medicine or procedure line priced at `ratio` × max_ref.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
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
     * R05: raises medicine quantities until the total is 10% above every other claim of the group.
     *
     * @param  array<int, array<string, mixed>>  $specs
     * @return array<string, mixed>
     */
    private function abovePeers(array $specs, int $index): array
    {
        $spec = $specs[$index];
        $peerTotals = [];

        foreach ($specs as $other => $candidate) {
            if ($other !== $index
                && $candidate['claim']['dx_code'] === $spec['claim']['dx_code']
                && $candidate['claim']['room_class'] === $spec['claim']['room_class']) {
                $peerTotals[] = $this->total($candidate);
            }
        }

        $target = intdiv(max($peerTotals) * 11, 10);

        while ($this->total($spec) <= $target) {
            foreach ($spec['lines'] as $position => $line) {
                if ($line['category'] === LineCategory::Obat) {
                    $spec['lines'][$position]['qty']++;
                }
            }
        }

        return $spec;
    }

    /**
     * R06: lengthens the stay to `los` days (the room line follows; other lines keep their dates).
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    private function extendStay(array $spec, int $los): array
    {
        $admission = CarbonImmutable::parse($spec['claim']['admission_date'], 'UTC');
        $spec['claim']['discharge_date'] = $admission->addDays($los)->toDateString();
        $spec['los'] = $los;

        foreach ($spec['lines'] as $position => $line) {
            if ($line['category'] === LineCategory::Kamar) {
                $spec['lines'][$position]['qty'] = max($los, 1);
            }
        }

        return $spec;
    }

    /**
     * R07: adds `count` procedures that the diagnosis does not allow, priced at their median.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    private function withMismatchedProcedures(array $spec, int $count): array
    {
        $allowed = $this->ref['procedures'][$spec['claim']['dx_code']];
        $candidates = array_values(array_diff($this->ref['all_procedures'], $allowed));

        foreach ($this->faker->randomElements($candidates, $count) as $code) {
            $spec['lines'][] = $this->line($code, LineCategory::Tindakan, $spec['claim']['room_class'], 1, $this->dayInStay($spec), noise: false);
        }

        return $spec;
    }

    /**
     * R08: adds the most expensive item of the category without indication for the diagnosis, with
     * a quantity that brings the claim total to at least `targetTotal`.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    private function withUnindicatedItem(array $spec, LineCategory $category, int $targetTotal): array
    {
        $dxCode = $spec['claim']['dx_code'];
        $roomClass = $spec['claim']['room_class'];
        $pool = $category === LineCategory::Obat ? $this->ref['all_medicines'] : $this->ref['all_examinations'];
        $indicated = [...($this->ref['medicines'][$dxCode] ?? []), ...($this->ref['examinations'][$dxCode] ?? [])];
        $candidates = array_values(array_diff($pool, $indicated));
        usort($candidates, fn (string $left, string $right): int => [$this->ref['tariffs']["{$right}|{$roomClass}"]['median'], $left]
            <=> [$this->ref['tariffs']["{$left}|{$roomClass}"]['median'], $right]);

        $code = $candidates[0];
        $price = $this->ref['tariffs']["{$code}|{$roomClass}"]['median'];
        $qty = max(1, (int) ceil(($targetTotal - $this->total($spec)) / $price));
        $spec['lines'][] = $this->rawLine($code, $category, $this->ref['names'][$code], $qty, $price, $this->dayInStay($spec));

        return $spec;
    }

    /**
     * R10: one line performed three days after discharge.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    private function withLineAfterDischarge(array $spec): array
    {
        $late = CarbonImmutable::parse($spec['claim']['discharge_date'], 'UTC')->addDays(3)->setTime(9, 0);

        foreach ($spec['lines'] as $position => $line) {
            if ($line['category'] === LineCategory::Obat) {
                $spec['lines'][$position]['performed_at'] = $late;
                break;
            }
        }

        return $spec;
    }

    /**
     * @return array<string, mixed>
     */
    private function line(string $code, LineCategory $category, string $roomClass, int $qty, CarbonImmutable $performedAt, bool $noise = true): array
    {
        $tariff = $this->ref['tariffs']["{$code}|{$roomClass}"];
        $price = $noise
            ? min((int) (round($tariff['median'] * (1 + $this->faker->numberBetween(-150, 150) / 1000) / 100) * 100), $tariff['max_ref'])
            : $tariff['median'];

        return $this->rawLine($code, $category, $this->ref['names'][$code], $qty, $price, $performedAt);
    }

    /**
     * @return array<string, mixed>
     */
    private function rawLine(string $code, LineCategory $category, string $description, int $qty, int $unitPrice, CarbonImmutable $performedAt): array
    {
        return [
            'item_code' => $code,
            'category' => $category,
            'description' => $description,
            'qty' => $qty,
            'unit_price' => $unitPrice.'.00',
            'performed_at' => $performedAt,
        ];
    }

    private function dayBetween(CarbonImmutable $admission, int $los): CarbonImmutable
    {
        return $admission->addDays($this->faker->numberBetween(0, $los))->setTime(9, 0);
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    private function dayInStay(array $spec): CarbonImmutable
    {
        return $this->dayBetween(CarbonImmutable::parse($spec['claim']['admission_date'], 'UTC'), $spec['los']);
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    private function total(array $spec): int
    {
        return array_sum(array_map(fn (array $line): int => (int) $line['unit_price'] * $line['qty'], $spec['lines']));
    }

    /**
     * The non-peer diagnosis with the shortest maximum stay (first by code on a tie).
     */
    private function shortestStayDiagnosis(): string
    {
        $diagnoses = $this->naturalDiagnoses;
        usort($diagnoses, fn (string $left, string $right): int => [$this->ref['diagnoses'][$left][1], $left] <=> [$this->ref['diagnoses'][$right][1], $right]);

        return $diagnoses[0];
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    private function receiveDocuments(Claim $claim, array $spec, bool $missingResume): void
    {
        $receivedAt = CarbonImmutable::parse(max($spec['claim']['admission_date'], $spec['claim']['discharge_date']), 'UTC')->addDay()->setTime(10, 0);

        foreach (ClaimDocument::query()->where('claim_id', $claim->id)->orderBy('id')->get() as $document) {
            if ($missingResume && $document->type === DocType::ResumeMedis) {
                continue;
            }

            $document->update([
                'status' => DocStatus::Received,
                'received_at' => $receivedAt,
                'content_text' => $document->type === DocType::ResumeMedis
                    ? $this->resumeText($spec)
                    : "HASIL PEMERIKSAAN PENUNJANG (SINTETIS)\nNo klaim: {$spec['claim']['claim_no']}\nHasil: dalam batas simulasi.",
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    private function resumeText(array $spec): string
    {
        $procedures = array_column(array_filter($spec['lines'], fn (array $line): bool => $line['category'] === LineCategory::Tindakan), 'item_code');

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
     * @return array{diagnoses: array<string, array{0: int, 1: int}>, procedures: array<string, list<string>>, medicines: array<string, list<string>>, examinations: array<string, list<string>>, tariffs: array<string, array{median: int, max_ref: int}>, names: array<string, string>, others: list<string>, all_procedures: list<string>, all_medicines: list<string>, all_examinations: list<string>, providers: list<int>, members: list<int>}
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

        $itemsOf = fn (string $category): array => RefItem::query()->where('category', $category)->orderBy('code')->pluck('code')->all();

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
            'others' => $itemsOf('lain'),
            'all_procedures' => RefProcedure::query()->orderBy('code')->pluck('code')->all(),
            'all_medicines' => $itemsOf('obat'),
            'all_examinations' => $itemsOf('penunjang'),
            'providers' => Provider::query()->orderBy('id')->pluck('id')->all(),
            'members' => Member::query()->orderBy('id')->pluck('id')->all(),
        ];
    }
}
