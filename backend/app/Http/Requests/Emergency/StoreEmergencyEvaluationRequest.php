<?php

namespace App\Http\Requests\Emergency;

use App\Domain\Emergency\Enums\EmergenciaEvaluacionPrioridad;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmergencyEvaluationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'consulta_medica_id' => ['nullable', 'integer'],
            'tipo' => ['required', Rule::in(['primaria', 'secundaria', 'reevaluacion'])],
            'prioridad' => ['required', Rule::enum(EmergenciaEvaluacionPrioridad::class)],
            'hallazgos' => ['nullable', 'string', 'max:10000'],
            'evaluado_en' => ['nullable', 'date'],
        ];
    }
}
