<?php

namespace App\Http\Requests\Inpatient;

use Illuminate\Foundation\Http\FormRequest;

class BedFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'servicio_hospitalario_id' => ['sometimes', 'integer', 'min:1'],
            'departamento_id' => ['sometimes', 'integer', 'min:1'],
            'edificio' => ['sometimes', 'string', 'max:100'],
            'piso' => ['sometimes', 'string', 'max:20'],
        ];
    }
}
