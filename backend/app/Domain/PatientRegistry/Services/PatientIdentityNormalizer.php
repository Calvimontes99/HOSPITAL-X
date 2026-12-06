<?php

namespace App\Domain\PatientRegistry\Services;

use Illuminate\Validation\ValidationException;

class PatientIdentityNormalizer
{
    /**
     * @param  array{tipo_documento: string, pais_emisor: string, numero_documento: string, complemento?: ?string}  $data
     * @return array{tipo_documento: string, pais_emisor: string, numero_documento: string, complemento: ?string, numero_normalizado: string, complemento_normalizado: string}
     */
    public function normalize(array $data): array
    {
        $type = strtolower(trim($data['tipo_documento']));
        $country = strtoupper(trim($data['pais_emisor']));
        $number = trim($data['numero_documento']);
        $complement = isset($data['complemento']) ? trim($data['complemento']) : null;
        $normalizedNumber = $this->normalizeToken($number);
        $normalizedComplement = $this->normalizeToken($complement ?? '');

        if ($type === 'ci' && $country !== 'BO') {
            throw ValidationException::withMessages([
                'documento.pais_emisor' => 'La cédula de identidad de Bolivia debe tener país emisor BO.',
            ]);
        }

        if ($type === 'ci' && ! ctype_digit($normalizedNumber)) {
            throw ValidationException::withMessages([
                'documento.numero_documento' => 'El número de CI debe contener solo dígitos; registre la extensión en complemento.',
            ]);
        }

        if ($normalizedNumber === '') {
            throw ValidationException::withMessages([
                'documento.numero_documento' => 'El número del documento debe contener letras o números.',
            ]);
        }

        return [
            'tipo_documento' => $type,
            'pais_emisor' => $country,
            'numero_documento' => $number,
            'complemento' => $complement === '' ? null : $complement,
            'numero_normalizado' => $normalizedNumber,
            'complemento_normalizado' => $normalizedComplement,
        ];
    }

    public function normalizeToken(string $value): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($value))) ?? '';
    }
}
