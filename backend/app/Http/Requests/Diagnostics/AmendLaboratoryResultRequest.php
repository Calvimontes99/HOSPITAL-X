<?php

namespace App\Http\Requests\Diagnostics;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AmendLaboratoryResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'analito' => ['required', 'string', 'min:1', 'max:120'],
            'valor_numerico' => ['nullable', 'numeric', 'required_without:valor_textual', 'prohibits:valor_textual'],
            'valor_textual' => ['nullable', 'string', 'max:10000', 'required_without:valor_numerico', 'prohibits:valor_numerico'],
            'unidad' => ['nullable', 'string', 'max:30'],
            'referencia' => ['nullable', 'string', 'max:120'],
            'anormalidad' => ['required', Rule::in(['normal', 'bajo', 'alto', 'critico', 'no_aplica'])],
            'comentario' => ['nullable', 'string', 'max:5000'],
            'motivo_enmienda' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }
}
