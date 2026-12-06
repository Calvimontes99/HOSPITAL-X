<?php

namespace App\Http\Requests\PatientRegistry;

use Illuminate\Foundation\Http\FormRequest;

class LinkEmergencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'emergencia_ingreso_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
