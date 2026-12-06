<?php

namespace App\Http\Requests\Admissions;

use Illuminate\Foundation\Http\FormRequest;

class AppointmentAvailabilityRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'fecha' => ['required', 'date_format:Y-m-d'],
            'medico_id' => ['nullable', 'integer'],
            'especialidad_id' => ['nullable', 'integer'],
            'servicio_hospitalario_id' => ['nullable', 'integer'],
        ];
    }
}
