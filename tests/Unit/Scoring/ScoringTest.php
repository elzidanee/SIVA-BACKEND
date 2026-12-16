<?php

declare(strict_types=1);

namespace Tests\Unit\Scoring;

use App\Domain\Rules\RuleFinding;
use App\Domain\Rules\ScoredFinding;
use App\Domain\Scoring\ActionSuggester;
use App\Domain\Scoring\FindingSummary;
use App\Domain\Scoring\LaneAssigner;
use App\Domain\Scoring\PriorityCalculator;
use App\Domain\Scoring\Scorer;
use App\Enums\DecisionAction;
use App\Enums\Lane;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ScoringTest extends TestCase
{
    public function test_finding_score_is_weight_times_severity_over_five_rounded_half_up(): void
    {
        $this->assertSame(30, ScoredFinding::fromWeight(RuleFinding::make('R01', 5, 'x'), 30)->score);
        $this->assertSame(9, ScoredFinding::fromWeight(RuleFinding::make('R04', 3, 'x'), 15)->score);
        $this->assertSame(2, ScoredFinding::fromWeight(RuleFinding::make('R09', 1, 'x'), 10)->score);
        $this->assertSame(8, ScoredFinding::fromWeight(RuleFinding::make('R07', 2, 'x'), 20)->score);
        $this->assertSame(3, ScoredFinding::fromWeight(RuleFinding::make('R04', 1, 'x'), 15)->score);
    }

    public function test_claim_score_is_capped_at_one_hundred(): void
    {
        $scorer = new Scorer;

        $this->assertSame(45, $scorer->score([new FindingSummary('R01', 5, 30), new FindingSummary('R04', 5, 15)]));
        $this->assertSame(100, $scorer->score(array_fill(0, 5, new FindingSummary('R01', 5, 30))));
        $this->assertSame(0, $scorer->score([]));
    }

    /**
     * @return array<string, array{int, string, list<FindingSummary>, Lane}>
     */
    public static function lanes(): array
    {
        return [
            'clean claim' => [0, '5000000.00', [], Lane::A],
            'low score, low severity' => [6, '5000000.00', [new FindingSummary('R04', 2, 6)], Lane::A],
            'severity three blocks lane A' => [6, '5000000.00', [new FindingSummary('R09', 3, 6)], Lane::B],
            'forcing rule blocks lane A' => [5, '5000000.00', [new FindingSummary('R10', 1, 4)], Lane::B],
            'score twenty is lane B' => [20, '5000000.00', [new FindingSummary('R07', 2, 8)], Lane::B],
            'score sixty is lane C' => [60, '5000000.00', [new FindingSummary('R01', 5, 30)], Lane::C],
            'high value is lane C' => [0, '20000000.00', [], Lane::C],
            'just below high value' => [0, '19999999.99', [], Lane::A],
        ];
    }

    /**
     * @param  list<FindingSummary>  $findings
     */
    #[DataProvider('lanes')]
    public function test_lane_assignment(int $score, string $total, array $findings, Lane $expected): void
    {
        $this->assertSame($expected, (new LaneAssigner)->assign($score, $total, $findings));
    }

    public function test_priority_combines_score_value_and_capped_age(): void
    {
        $calculator = new PriorityCalculator;
        $created = CarbonImmutable::parse('2026-12-15 00:00:00', 'UTC');

        $this->assertSame('0.00', $calculator->calculate(0, '18400000.00', $created, $created));
        // 33 × ln(1 + 18.4) × (1 + 0/72)
        $this->assertSame(number_format(round(33 * log(19.4), 2), 2, '.', ''), $calculator->calculate(33, '18400000.00', $created, $created));
        // Age is capped at 72 hours, doubling the priority at most.
        $this->assertSame(
            $calculator->calculate(10, '1000000.00', $created, $created->addHours(72)),
            $calculator->calculate(10, '1000000.00', $created, $created->addHours(500)),
        );
        $this->assertSame(number_format(round(10 * log(2) * 2, 2), 2, '.', ''), $calculator->calculate(10, '1000000.00', $created, $created->addHours(72)));
    }

    public function test_suggested_action_is_hold_for_high_score_or_missing_documents_and_never_reject(): void
    {
        $suggester = new ActionSuggester;

        $this->assertSame(DecisionAction::Release, $suggester->suggest(19, false));
        $this->assertSame(DecisionAction::Hold, $suggester->suggest(20, false));
        $this->assertSame(DecisionAction::Hold, $suggester->suggest(0, true));
    }
}
