<?php

namespace App\Http\Requests\Clinical;

use App\Domain\Clinical\Enums\SignoVitalTipo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordVitalSignRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'origen_tipo' => ['required', Rule::in(['triaje', 'valoracion_enfermeria'])],
            'origen_id' => ['required', 'integer'],
            'tipo' => ['required', Rule::enum(SignoVitalTipo::class)],
            'valor' => ['required', 'numeric', 'min:0', 'max:99999999.9999'],
            'unidad' => ['required', 'string', 'max:20'],
            'medido_en' => ['nullable', 'date'],
        ];
    }
}
