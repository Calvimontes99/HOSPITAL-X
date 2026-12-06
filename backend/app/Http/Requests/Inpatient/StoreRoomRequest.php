<?php

namespace App\Http\Requests\Inpatient;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'departamento_id' => ['required', 'integer', 'min:1'],
            'servicio_hospitalario_id' => ['nullable', 'integer', 'min:1'],
            'edificio' => ['nullable', 'string', 'max:100'],
            'piso' => ['nullable', 'string', 'max:20'],
            'codigo' => ['required', 'string', 'min:1', 'max:30'],
            'nombre' => ['nullable', 'string', 'max:255'],
            'tipo' => ['sometimes', Rule::in(['general', 'aislamiento', 'uci', 'emergencia', 'otro'])],
        ];
    }
}
