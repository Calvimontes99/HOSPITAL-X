<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class StorePrescriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'indicaciones_generales' => ['nullable', 'string', 'max:10000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.presentacion_medicamento_id' => ['required', 'integer', 'min:1'],
            'items.*.dosis' => ['required', 'numeric', 'gt:0'],
            'items.*.unidad_dosis' => ['required', 'string', 'max:40'],
            'items.*.via_administracion' => ['required', 'string', 'max:80'],
            'items.*.frecuencia' => ['required', 'string', 'max:120'],
            'items.*.duracion_dias' => ['nullable', 'integer', 'gt:0', 'max:3650'],
            'items.*.cantidad_prescrita' => ['required', 'numeric', 'gt:0'],
            'items.*.indicaciones' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
