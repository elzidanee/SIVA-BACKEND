<?php

declare(strict_types=1);

namespace App\Agent\Validators;

/**
 * Validates tool inputs and outputs against the JSON Schema subset the tools use:
 * type (object, array, string, integer, boolean, null and unions), properties, required,
 * additionalProperties: false, items, enum, pattern, minimum and maxItems.
 */
final class ToolInputValidator
{
    /**
     * @param  array<string, mixed>  $schema
     * @return list<string> error messages; empty when valid
     */
    public function validate(mixed $value, array $schema, string $path = '$'): array
    {
        $errors = [];

        if (isset($schema['type']) && ! $this->matchesType($value, $schema['type'])) {
            return ["{$path}: tipe harus ".implode('|', (array) $schema['type'])];
        }

        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            $errors[] = "{$path}: nilai tidak diizinkan";
        }

        if (is_string($value) && isset($schema['maxLength']) && mb_strlen($value) > $schema['maxLength']) {
            $errors[] = "{$path}: maksimal {$schema['maxLength']} karakter";
        }

        if (is_string($value) && isset($schema['pattern']) && preg_match('/'.$schema['pattern'].'/', $value) !== 1) {
            $errors[] = "{$path}: format tidak sesuai";
        }

        if (is_int($value) && isset($schema['minimum']) && $value < $schema['minimum']) {
            $errors[] = "{$path}: minimal {$schema['minimum']}";
        }

        if (is_array($value) && array_is_list($value) && isset($schema['items'])) {
            if (isset($schema['maxItems']) && count($value) > $schema['maxItems']) {
                $errors[] = "{$path}: maksimal {$schema['maxItems']} item";
            }

            if (isset($schema['minItems']) && count($value) < $schema['minItems']) {
                $errors[] = "{$path}: minimal {$schema['minItems']} item";
            }

            foreach ($value as $index => $item) {
                array_push($errors, ...$this->validate($item, $schema['items'], "{$path}[{$index}]"));
            }
        }

        if (is_array($value) && ($schema['type'] ?? null) === 'object') {
            array_push($errors, ...$this->validateObject($value, $schema, $path));
        }

        return $errors;
    }

    /**
     * @param  array<mixed>  $value
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private function validateObject(array $value, array $schema, string $path): array
    {
        $errors = [];
        $properties = $schema['properties'] ?? [];

        foreach ($schema['required'] ?? [] as $required) {
            if (! array_key_exists($required, $value)) {
                $errors[] = "{$path}.{$required}: wajib ada";
            }
        }

        foreach ($value as $key => $item) {
            if (isset($properties[$key])) {
                array_push($errors, ...$this->validate($item, $properties[$key], "{$path}.{$key}"));
            } elseif (($schema['additionalProperties'] ?? true) === false) {
                $errors[] = "{$path}.{$key}: properti tidak dikenal";
            }
        }

        return $errors;
    }

    /**
     * @param  string|list<string>  $type
     */
    private function matchesType(mixed $value, string|array $type): bool
    {
        foreach ((array) $type as $candidate) {
            $matches = match ($candidate) {
                'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
                'array' => is_array($value) && array_is_list($value),
                'string' => is_string($value),
                'integer' => is_int($value),
                'boolean' => is_bool($value),
                'null' => $value === null,
                default => false,
            };

            if ($matches) {
                return true;
            }
        }

        return false;
    }
}
