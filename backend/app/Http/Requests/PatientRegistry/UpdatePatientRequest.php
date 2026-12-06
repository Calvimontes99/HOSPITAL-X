<?php

namespace App\Http\Requests\PatientRegistry;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePatientRequest extends FormRequest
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
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->hasAny([
                    'nombres',
                    'apellidos',
                    'segundo_apellido',
                    'fecha_nacimiento',
                    'sexo',
                    'genero',
                    'nacionalidad',
                ])) {
                    $validator->errors()->add('patient', 'Indique al menos un dato permitido para actualizar.');
                }
            },
        ];
    }
}
