<?php

declare(strict_types=1);

namespace App\Domain\Rules\Rules;

use App\Domain\Rules\Contracts\Rule;
use App\Domain\Rules\RuleContext;
use App\Domain\Rules\RuleFinding;
use App\Domain\Rules\SeverityBands;
use App\Domain\Scoring\Percentile;

/**
 * R05 Total di atas pembanding: the percentile of the total amount among other claims with the same
 * diagnosis and room class (at least 10 peers, this claim excluded) is ≥ 95. Severity ≥95→3,
 * ≥98→4, ≥99.5→5.
 */
final class PeerTotalRule implements Rule
{
    public const DEFAULT_MIN_PEERS = 10;

    /** @var list<array{0: string, 1: int}> */
    private const DEFAULT_BANDS = [['99.5', 5], ['98', 4], ['95', 3]];

    public function code(): string
    {
        return 'R05';
    }

    public function evaluate(RuleContext $ctx): ?RuleFinding
    {
        $claim = $ctx->claim;
        $peers = $ctx->history->peers($claim);

        if ($peers->count() < (int) $ctx->param('R05', 'min_peers', self::DEFAULT_MIN_PEERS)) {
            return null;
        }

        $percentile = Percentile::rank($claim->total_amount, $peers->pluck('total_amount')->all());
        $severity = SeverityBands::atLeast($percentile, $ctx->param('R05', 'severity_bands', self::DEFAULT_BANDS));

        if ($severity === null) {
            return null;
        }

        return RuleFinding::make(
            'R05',
            $severity,
            "Total klaim berada pada persentil {$percentile} dibanding {$peers->count()} klaim lain dengan diagnosis {$claim->dx_code} dan kelas {$claim->room_class}. Perlu ditinjau.",
            refs: [['dx_code' => $claim->dx_code, 'room_class' => $claim->room_class]],
            values: [
                'total_amount' => $claim->total_amount,
                'peer_count' => $peers->count(),
                'percentile' => $percentile,
            ],
        );
    }
}
