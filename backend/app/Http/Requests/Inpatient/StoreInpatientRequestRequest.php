<?php

namespace App\Http\Requests\Inpatient;

use Illuminate\Foundation\Http\FormRequest;

class StoreInpatientRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'servicio_solicitado_id' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'min:3', 'max:2000'],
            'indicacion' => ['required', 'string', 'min:3', 'max:10000'],
            'evaluacion_emergencia_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
