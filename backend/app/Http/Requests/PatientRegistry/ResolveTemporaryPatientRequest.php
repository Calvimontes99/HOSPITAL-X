<?php

namespace App\Http\Requests\PatientRegistry;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ResolveTemporaryPatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'nombres' => ['sometimes', 'nullable', 'string', 'max:120'],
            'apellidos' => ['sometimes', 'nullable', 'string', 'max:120'],
            'segundo_apellido' => ['sometimes', 'nullable', 'string', 'max:120'],
            'fecha_nacimiento' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'sexo' => ['sometimes', 'string', 'in:femenino,masculino,intersexual,desconocido'],
            'genero' => ['sometimes', 'nullable', 'string', 'max:80'],
            'nacionalidad' => ['sometimes', 'nullable', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
            'confirmar_coincidencia_numero_base' => ['sometimes', 'boolean'],
            'documento' => ['required', 'array'],
            ...PatientDocumentRules::rules(),
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $document = $this->input('documento');

                if (is_array($document) && PatientDocumentRules::hasInvalidCountryForBolivianCi($document)) {
                    $validator->errors()->add('documento.pais_emisor', 'La cédula de identidad de Bolivia debe tener país emisor BO.');
                }

                if (is_array($document) && PatientDocumentRules::hasInvalidNumberForBolivianCi($document)) {
                    $validator->errors()->add('documento.numero_documento', 'El número de CI debe contener solo dígitos; registre la extensión en complemento.');
                }
            },
        ];
    }
}
