<?php

namespace App\Http\Requests\PatientRegistry;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StorePatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'nombres' => ['nullable', 'string', 'max:120', 'required_without_all:apellidos,segundo_apellido'],
            'apellidos' => ['nullable', 'string', 'max:120', 'required_without_all:nombres,segundo_apellido'],
            'segundo_apellido' => ['nullable', 'string', 'max:120', 'required_without_all:nombres,apellidos'],
            'fecha_nacimiento' => ['nullable', 'date', 'before_or_equal:today'],
            'sexo' => ['sometimes', 'string', 'in:femenino,masculino,intersexual,desconocido'],
            'genero' => ['nullable', 'string', 'max:80'],
            'nacionalidad' => ['nullable', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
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
