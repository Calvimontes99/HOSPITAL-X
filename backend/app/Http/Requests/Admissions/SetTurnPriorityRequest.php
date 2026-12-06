<?php

namespace App\Http\Requests\Admissions;

use Illuminate\Foundation\Http\FormRequest;

class SetTurnPriorityRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'prioridad' => ['required', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
