<?php

namespace App\Http\Requests\PatientRegistry;

use Illuminate\Foundation\Http\FormRequest;

class StoreTemporaryPatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'nombres' => ['nullable', 'string', 'max:120'],
            'apellidos' => ['nullable', 'string', 'max:120'],
            'segundo_apellido' => ['nullable', 'string', 'max:120'],
            'fecha_nacimiento' => ['nullable', 'date', 'before_or_equal:today'],
            'sexo' => ['sometimes', 'string', 'in:femenino,masculino,intersexual,desconocido'],
            'genero' => ['nullable', 'string', 'max:80'],
            'nacionalidad' => ['nullable', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
        ];
    }
}
