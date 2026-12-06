<?php

namespace App\Http\Requests\PatientRegistry;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class PatientDocumentRules
{
    /**
     * @return array<string, array<int, string|In>>
     */
    public static function rules(string $prefix = 'documento'): array
    {
        return [
            "{$prefix}.tipo_documento" => ['required', 'string', Rule::in(['ci', 'pasaporte', 'otro'])],
            "{$prefix}.pais_emisor" => ['required', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
            "{$prefix}.numero_documento" => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9][A-Za-z0-9 .\\/-]*$/'],
            "{$prefix}.complemento" => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9 .\\/-]*$/'],
        ];
    }

    public static function hasInvalidCountryForBolivianCi(array $data): bool
    {
        return ($data['tipo_documento'] ?? null) === 'ci'
            && strtoupper((string) ($data['pais_emisor'] ?? '')) !== 'BO';
    }

    public static function hasInvalidNumberForBolivianCi(array $data): bool
    {
        if (($data['tipo_documento'] ?? null) !== 'ci' || ! is_string($data['numero_documento'] ?? null)) {
            return false;
        }

        $number = preg_replace('/[^A-Za-z0-9]/', '', $data['numero_documento']) ?? '';

        return $number === '' || ! ctype_digit($number);
    }
}
