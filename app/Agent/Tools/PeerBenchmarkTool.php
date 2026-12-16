<?php

declare(strict_types=1);

namespace App\Agent\Tools;

use App\Agent\Tools\Contracts\Tool;
use App\Domain\Claims\ClaimHistory;
use App\Domain\Claims\LengthOfStay;
use App\Domain\Rules\Rules\PeerTotalRule;
use App\Domain\Scoring\Percentile;

/**
 * peer_benchmark (R0): the claim's total and length-of-stay percentiles among other claims with the
 * same diagnosis and room class. Fewer than 10 peers → `insufficient_data` and no percentiles.
 */
final class PeerBenchmarkTool implements Tool
{
    public function __construct(private readonly ClaimHistory $history) {}

    public function name(): string
    {
        return 'peer_benchmark';
    }

    public function risk(): string
    {
        return 'R0';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['claim_id'],
            'additionalProperties' => false,
            'properties' => ['claim_id' => ['type' => 'integer', 'minimum' => 1]],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['n', 'total_percentile', 'los_percentile', 'insufficient_data'],
            'properties' => [
                'n' => ['type' => 'integer'],
                'total_percentile' => ['type' => ['string', 'null']],
                'los_percentile' => ['type' => ['string', 'null']],
                'insufficient_data' => ['type' => 'boolean'],
            ],
        ];
    }

    public function execute(array $input, ToolContext $ctx): array
    {
        $ctx->assertOwnClaim($input);
        $claim = $ctx->claim;
        $peers = $this->history->peers($claim);
        $count = $peers->count();

        if ($count < PeerTotalRule::DEFAULT_MIN_PEERS) {
            return ['n' => $count, 'total_percentile' => null, 'los_percentile' => null, 'insufficient_data' => true];
        }

        return [
            'n' => $count,
            'total_percentile' => Percentile::rank($claim->total_amount, $peers->pluck('total_amount')->all()),
            'los_percentile' => Percentile::rank((string) LengthOfStay::days($claim), $peers->map(fn (array $peer): string => (string) $peer['los'])->all()),
            'insufficient_data' => false,
        ];
    }
}
