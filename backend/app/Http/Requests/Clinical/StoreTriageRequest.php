<?php

namespace App\Http\Requests\Clinical;

use App\Domain\Clinical\Enums\SignoVitalTipo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTriageRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'nivel_prioridad' => ['required', 'integer', 'between:1,5'],
            'motivo_consulta' => ['required', 'string', 'max:5000'],
            'evaluacion' => ['nullable', 'string', 'max:10000'],
            'signos_vitales' => ['sometimes', 'array', 'max:10'],
            'signos_vitales.*.tipo' => ['required', 'distinct', Rule::enum(SignoVitalTipo::class)],
            'signos_vitales.*.valor' => ['required', 'numeric', 'min:0', 'max:99999999.9999'],
            'signos_vitales.*.unidad' => ['required', 'string', 'max:20'],
            'signos_vitales.*.medido_en' => ['nullable', 'date'],
        ];
    }
}
