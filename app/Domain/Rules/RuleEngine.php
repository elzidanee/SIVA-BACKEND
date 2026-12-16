<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Claims\ClaimHistory;
use App\Domain\Reference\ReferenceRepository;
use App\Models\Claim;
use App\Models\Rule as RuleConfig;
use App\Models\RulePack;
use RuntimeException;

/**
 * Runs the enabled rules of the active rule pack on a claim (PRD 9.1).
 */
final class RuleEngine
{
    public function __construct(
        private readonly RuleRegistry $registry,
        private readonly ReferenceRepository $reference,
        private readonly ClaimHistory $history,
    ) {}

    /**
     * @return list<ScoredFinding>
     */
    public function run(Claim $claim): array
    {
        return $this->evaluate($claim, null);
    }

    /**
     * @param  list<string>  $codes
     * @return list<ScoredFinding>
     */
    public function runOnly(Claim $claim, array $codes): array
    {
        return $this->evaluate($claim, $codes);
    }

    public function activePack(): RulePack
    {
        $pack = RulePack::query()->where('active', true)->with('rules')->first();

        if ($pack === null) {
            throw new RuntimeException('Tidak ada paket aturan aktif.');
        }

        return $pack;
    }

    /**
     * @param  list<string>|null  $codes
     * @return list<ScoredFinding>
     */
    private function evaluate(Claim $claim, ?array $codes): array
    {
        /** @var array<string, RuleConfig> $configs */
        $configs = $this->activePack()->rules
            ->where('enabled', true)
            ->keyBy('code')
            ->all();

        $context = new RuleContext(
            $claim,
            $this->reference,
            $this->history,
            array_map(static fn (RuleConfig $config): array => $config->params ?? [], $configs),
        );

        $results = [];

        foreach ($this->registry->all() as $code => $rule) {
            $config = $configs[$code] ?? null;

            if ($config === null || ($codes !== null && ! in_array($code, $codes, true))) {
                continue;
            }

            $finding = $rule->evaluate($context);

            if ($finding !== null) {
                $results[] = ScoredFinding::fromWeight($finding, $config->weight);
            }
        }

        return $results;
    }
}
