<?php

declare(strict_types=1);

namespace App\Domain\Reference;

use App\Models\RefDiagnosis;
use App\Models\RefDxItem;
use App\Models\RefDxProcedure;
use App\Models\RefItem;
use App\Models\RefProcedure;
use App\Models\RefTariff;

/**
 * Read access to the fictitious reference tables (ref_*), memoised per instance.
 */
final class ReferenceRepository
{
    /** @var array<string, RefTariff|null> */
    private array $tariffs = [];

    /** @var array<string, RefDiagnosis|null> */
    private array $diagnoses = [];

    /** @var array<string, list<string>> */
    private array $allowedProcedures = [];

    /** @var array<string, list<string>> */
    private array $indicatedItems = [];

    /** @var array<string, bool>|null */
    private ?array $procedureCodes = null;

    /** @var array<string, bool>|null */
    private ?array $itemCodes = null;

    public function diagnosis(string $code): ?RefDiagnosis
    {
        if (! array_key_exists($code, $this->diagnoses)) {
            $this->diagnoses[$code] = RefDiagnosis::query()->find($code);
        }

        return $this->diagnoses[$code];
    }

    /**
     * Procedure codes allowed for a diagnosis (ref_dx_procedure).
     *
     * @return list<string>
     */
    public function allowedProcedures(string $dxCode): array
    {
        return $this->allowedProcedures[$dxCode] ??= RefDxProcedure::query()
            ->where('dx_code', $dxCode)->orderBy('procedure_code')->pluck('procedure_code')->all();
    }

    /**
     * Item codes with an indication for a diagnosis (ref_dx_item).
     *
     * @return list<string>
     */
    public function indicatedItems(string $dxCode): array
    {
        return $this->indicatedItems[$dxCode] ??= RefDxItem::query()
            ->where('dx_code', $dxCode)->orderBy('item_code')->pluck('item_code')->all();
    }

    public function procedureExists(string $code): bool
    {
        $this->procedureCodes ??= array_fill_keys(RefProcedure::query()->pluck('code')->all(), true);

        return isset($this->procedureCodes[$code]);
    }

    public function itemExists(string $code): bool
    {
        $this->itemCodes ??= array_fill_keys(RefItem::query()->pluck('code')->all(), true);

        return isset($this->itemCodes[$code]);
    }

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
