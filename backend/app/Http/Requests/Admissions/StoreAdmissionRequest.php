<?php

namespace App\Http\Requests\Admissions;

use App\Domain\Admissions\Enums\EpisodioTipo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAdmissionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'idempotency_key' => $this->header('Idempotency-Key') ?? $this->input('idempotency_key'),
        ]);
    }

    public function rules(): array
    {
        return [
            'paciente_id' => ['nullable', 'required_without_all:codigo_temporal,cita_id', 'integer'],
            'codigo_temporal' => ['nullable', 'required_without_all:paciente_id,cita_id', 'string', 'max:80'],
            'cita_id' => ['nullable', 'required_without_all:paciente_id,codigo_temporal', 'integer'],
            'cola_atencion_id' => ['required', 'integer'],
            'tipo' => ['required', Rule::enum(EpisodioTipo::class)],
            'motivo_ingreso' => ['nullable', 'string', 'max:5000'],
            'modo_llegada' => ['exclude_unless:tipo,emergencia', 'nullable', Rule::in(['a_pie', 'ambulancia', 'referido', 'transferido', 'otro'])],
            'procedencia' => ['exclude_unless:tipo,emergencia', 'nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }
}
