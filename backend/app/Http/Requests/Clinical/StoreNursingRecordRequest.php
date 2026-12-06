<?php

namespace App\Http\Requests\Clinical;

use App\Domain\Clinical\Enums\SignoVitalTipo;
use App\Domain\Pharmacy\Enums\AdministracionMedicamentoEstado;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreNursingRecordRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        $vitalTypes = array_map(static fn (SignoVitalTipo $type): string => $type->value, SignoVitalTipo::cases());

        return [
            'idempotency_key' => ['required', 'uuid'],
            'tipo' => ['required', Rule::in(['valoracion', 'intervencion', 'observacion', 'medicacion', 'procedimiento', 'otro'])],
            'nota' => ['nullable', 'string', 'max:10000'],
            'registrado_en' => ['nullable', 'date'],
            'valoracion' => ['required_if:tipo,valoracion', 'prohibited_unless:tipo,valoracion', 'array'],
            'valoracion.nivel_consciencia' => ['required_with:valoracion', Rule::in(['alerta', 'somnoliento', 'confuso', 'inconsciente', 'no_evaluado'])],
            'valoracion.riesgo_caida' => ['required_with:valoracion', Rule::in(['bajo', 'moderado', 'alto', 'no_evaluado'])],
            'valoracion.movilidad' => ['required_with:valoracion', Rule::in(['independiente', 'asistida', 'dependiente', 'no_evaluada'])],
            'valoracion.evaluacion_piel' => ['nullable', 'string', 'max:5000'],
            'valoracion.observaciones' => ['nullable', 'string', 'max:5000'],
            'signos_vitales' => ['sometimes', 'prohibited_unless:tipo,valoracion', 'array', 'max:10'],
            'signos_vitales.*.tipo' => ['required', 'distinct', Rule::in($vitalTypes)],
            'signos_vitales.*.valor' => ['required', 'numeric', 'min:0', 'max:99999999.9999'],
            'signos_vitales.*.unidad' => ['required', 'string', 'max:20'],
            'signos_vitales.*.medido_en' => ['nullable', 'date'],
            'procedimiento' => ['required_if:tipo,procedimiento', 'prohibited_unless:tipo,procedimiento', 'array'],
            'procedimiento.codigo' => ['nullable', 'string', 'max:40'],
            'procedimiento.nombre' => ['required_with:procedimiento', 'string', 'max:255'],
            'procedimiento.resultado' => ['nullable', 'string', 'max:5000'],
            'procedimiento.realizado_en' => ['nullable', 'date'],
            'medicacion' => ['required_if:tipo,medicacion', 'prohibited_unless:tipo,medicacion', 'array'],
            'medicacion.receta_item_id' => ['required_with:medicacion', 'integer'],
            'medicacion.estado' => ['required_with:medicacion', Rule::enum(AdministracionMedicamentoEstado::class)],
            'medicacion.dosis_administrada' => ['required_if:medicacion.estado,administrado', 'numeric', 'gt:0', 'max:9999999999.9999'],
            'medicacion.unidad_dosis' => ['required_if:medicacion.estado,administrado', 'string', 'max:40'],
            'medicacion.administrado_en' => ['nullable', 'required_if:medicacion.estado,administrado', 'date'],
            'medicacion.motivo_omision' => [
                Rule::requiredIf(fn (): bool => $this->input('tipo') === 'medicacion'
                    && $this->input('medicacion.estado') !== 'administrado'),
                'nullable',
                'string',
                'min:3',
                'max:2000',
            ],
            'medicacion.observaciones' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
