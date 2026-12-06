<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class StoreMedicalNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'contenido' => ['nullable', 'string', 'max:50000'],
            'soap_subjetivo' => ['required', 'string', 'min:1', 'max:20000'],
            'soap_objetivo' => ['required', 'string', 'min:1', 'max:20000'],
            'soap_evaluacion' => ['required', 'string', 'min:1', 'max:20000'],
            'soap_plan' => ['required', 'string', 'min:1', 'max:20000'],
        ];
    }
}
