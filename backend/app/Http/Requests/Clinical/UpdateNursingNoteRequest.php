<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class UpdateNursingNoteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'nota' => ['required', 'string', 'max:10000'],
            'justificacion' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }
}
