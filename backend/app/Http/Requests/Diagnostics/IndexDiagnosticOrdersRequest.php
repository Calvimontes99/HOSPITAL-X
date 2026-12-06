<?php

namespace App\Http\Requests\Diagnostics;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexDiagnosticOrdersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'estado' => ['sometimes', Rule::in([
                'ordenada',
                'pendiente_muestra',
                'recolectada',
                'en_proceso',
                'resultada',
                'verificada',
                'programada',
                'realizada',
                'informada',
                'cancelada',
            ])],
            'paciente_id' => ['sometimes', 'integer', 'min:1'],
            'desde' => ['sometimes', 'date'],
            'hasta' => ['sometimes', 'date', 'after_or_equal:desde'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
