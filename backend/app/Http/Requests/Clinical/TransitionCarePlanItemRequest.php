<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionCarePlanItemRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'estado' => ['required', Rule::in(['completado', 'omitido', 'cancelado'])],
            'resultado' => ['nullable', 'string', 'max:5000'],
            'motivo' => ['required_if:estado,omitido,cancelado', 'nullable', 'string', 'min:3', 'max:2000'],
        ];
    }
}
