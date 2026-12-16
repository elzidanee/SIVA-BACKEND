<?php

declare(strict_types=1);

namespace App\Domain\Reference;

use App\Models\RefTariff;

/**
 * Read access to the fictitious reference tables (ref_*), memoised per instance.
 */
final class ReferenceRepository
{
    /** @var array<string, RefTariff|null> */
    private array $tariffs = [];

    public function tariff(string $itemCode, string $roomClass): ?RefTariff
    {
        $key = "{$itemCode}|{$roomClass}";

        if (! array_key_exists($key, $this->tariffs)) {
            $this->tariffs[$key] = RefTariff::query()
                ->where('item_code', $itemCode)
                ->where('room_class', $roomClass)
                ->first();
        }

        return $this->tariffs[$key];
    }
}
