<?php

namespace App\Http\Requests\Clinical;

use App\Domain\Clinical\Enums\SignoVitalTipo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTriageProtocolRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'codigo' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/'],
            'version' => ['required', 'string', 'max:30'],
            'nombre' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'signos_requeridos' => ['present', 'array', 'max:10'],
            'signos_requeridos.*' => ['required', 'distinct', Rule::enum(SignoVitalTipo::class)],
            'niveles' => ['required', 'array', 'size:5'],
            'niveles.*.nivel_prioridad' => ['required', 'integer', 'distinct', 'between:1,5'],
            'niveles.*.codigo' => ['required', 'string', 'max:40', 'distinct'],
            'niveles.*.nombre' => ['required', 'string', 'max:120'],
            'niveles.*.criterios' => ['required', 'string', 'max:5000'],
        ];
    }
}
