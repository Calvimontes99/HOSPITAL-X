<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class ChangeTriagePriorityRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'nivel_prioridad' => ['required', 'integer', 'between:1,5'],
            'justificacion' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }
}
