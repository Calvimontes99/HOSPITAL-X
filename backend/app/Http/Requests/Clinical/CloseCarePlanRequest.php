<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CloseCarePlanRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'estado' => ['required', Rule::in(['completado', 'cancelado'])],
            'motivo' => ['required_if:estado,cancelado', 'nullable', 'string', 'min:3', 'max:2000'],
        ];
    }
}
