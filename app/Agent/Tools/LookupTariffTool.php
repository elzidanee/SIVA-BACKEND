<?php

declare(strict_types=1);

namespace App\Agent\Tools;

use App\Agent\Tools\Contracts\Tool;
use App\Domain\Reference\ReferenceRepository;

/**
 * lookup_tariff (R0): the reference median and max_ref for an item and room class, or nulls.
 */
final class LookupTariffTool implements Tool
{
    public function __construct(private readonly ReferenceRepository $reference) {}

    public function name(): string
    {
        return 'lookup_tariff';
    }

    public function risk(): string
    {
        return 'R0';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['item_code', 'room_class'],
            'additionalProperties' => false,
            'properties' => [
                'item_code' => ['type' => 'string', 'pattern' => '^[A-Z]{2}[0-9]{3}$'],
                'room_class' => ['type' => 'string', 'enum' => ['K1', 'K2', 'K3']],
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['item_code', 'room_class', 'median', 'max_ref'],
            'properties' => [
                'item_code' => ['type' => 'string'],
                'room_class' => ['type' => 'string'],
                'median' => ['type' => ['string', 'null']],
                'max_ref' => ['type' => ['string', 'null']],
            ],
        ];
    }

    public function execute(array $input, ToolContext $ctx): array
    {
        $tariff = $this->reference->tariff($input['item_code'], $input['room_class']);

        return [
            'item_code' => $input['item_code'],
            'room_class' => $input['room_class'],
            'median' => $tariff?->median,
            'max_ref' => $tariff?->max_ref,
        ];
    }
}
