<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMedicalConsultationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'servicio_hospitalario_id' => ['required', 'integer', 'min:1'],
            'especialidad_id' => ['nullable', 'integer', 'min:1'],
            'tipo' => ['sometimes', Rule::in(['consulta', 'control', 'interconsulta', 'emergencia', 'otro'])],
            'motivo_consulta' => ['nullable', 'string', 'max:10000'],
        ];
    }
}
