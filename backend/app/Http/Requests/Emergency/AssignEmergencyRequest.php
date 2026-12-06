<?php

namespace App\Http\Requests\Emergency;

use Illuminate\Foundation\Http\FormRequest;

class AssignEmergencyRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'servicio_hospitalario_id' => ['nullable', 'required_without:responsable_personal_hospitalario_id', 'integer'],
            'responsable_personal_hospitalario_id' => ['nullable', 'required_without:servicio_hospitalario_id', 'integer'],
        ];
    }
}
