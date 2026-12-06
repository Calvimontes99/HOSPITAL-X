<?php

namespace App\Http\Requests\Emergency;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionEmergencyRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'estado' => ['required', Rule::in(['triaje', 'en_evaluacion', 'alta', 'transferido'])],
            'motivo' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }
}
