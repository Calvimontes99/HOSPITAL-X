<?php

namespace App\Http\Requests\PatientRegistry;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SearchPatientsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'term' => ['nullable', 'string', 'max:120'],
            'documento' => ['sometimes', 'array', 'min:1'],
            'documento.tipo_documento' => ['required_with:documento', 'string', 'in:ci,pasaporte,otro'],
            'documento.pais_emisor' => ['required_with:documento', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
            'documento.numero_documento' => ['required_with:documento', 'string', 'max:120', 'regex:/^[A-Za-z0-9][A-Za-z0-9 .\\/-]*$/'],
            'documento.complemento' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9 .\\/-]*$/'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $document = $this->input('documento');

                if (! $this->filled('term') && (! is_array($document) || $document === [])) {
                    $validator->errors()->add('term', 'Proporcione un término o documento para buscar.');
                }

                if (is_array($document) && PatientDocumentRules::hasInvalidCountryForBolivianCi($document)) {
                    $validator->errors()->add('documento.pais_emisor', 'La cédula de identidad de Bolivia debe tener país emisor BO.');
                }

                if (is_array($document) && PatientDocumentRules::hasInvalidNumberForBolivianCi($document)) {
                    $validator->errors()->add('documento.numero_documento', 'El número de CI debe contener solo dígitos; registre la extensión en complemento.');
                }
            },
        ];
    }
}
