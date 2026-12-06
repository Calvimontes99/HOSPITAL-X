<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClinicalDiagnosisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'catalogo_diagnostico_id' => ['required', 'integer', 'min:1'],
            'es_principal' => ['sometimes', 'boolean'],
            'certeza' => ['sometimes', Rule::in(['presuntivo', 'confirmado', 'descartado', 'resuelto'])],
            'observaciones' => ['nullable', 'string', 'max:10000'],
        ];
    }
}
