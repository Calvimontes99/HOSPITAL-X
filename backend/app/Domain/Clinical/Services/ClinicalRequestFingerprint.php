<?php

namespace App\Domain\Clinical\Services;

class ClinicalRequestFingerprint
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function make(array $data): string
    {
        return hash('sha256', json_encode(self::canonicalize($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private static function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(self::canonicalize(...), $value);
        }

        ksort($value);

        foreach ($value as $key => $item) {
            $value[$key] = self::canonicalize($item);
        }

        return $value;
    }
}
