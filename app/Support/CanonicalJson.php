<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Canonical JSON for hashing (PRD 11.1): object keys sorted recursively, no whitespace,
 * unescaped unicode and slashes, list order kept, and no floats (money and decimals are strings).
 */
final class CanonicalJson
{
    public static function encode(mixed $data): string
    {
        return json_encode(
            self::normalize($data, '$'),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );
    }

    public static function hash(mixed $data): string
    {
        return hash('sha256', self::encode($data));
    }

    private static function normalize(mixed $value, string $path): mixed
    {
        if (is_float($value)) {
            throw new InvalidArgumentException("CanonicalJson menolak float di {$path}; kirim sebagai string.");
        }

        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if (is_object($value)) {
            throw new InvalidArgumentException("CanonicalJson hanya menerima array dan skalar (di {$path}).");
        }

        if (! is_array($value)) {
            return $value;
        }

        $normalized = [];

        foreach ($value as $key => $item) {
            $normalized[$key] = self::normalize($item, "{$path}.{$key}");
        }

        if (! array_is_list($normalized)) {
            ksort($normalized, SORT_STRING);
        }

        return $normalized;
    }
}
