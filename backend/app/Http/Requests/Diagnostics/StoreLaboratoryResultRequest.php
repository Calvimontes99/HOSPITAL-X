<?php

namespace App\Http\Requests\Diagnostics;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLaboratoryResultRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'muestra_id' => ['required', 'integer', 'min:1'],
            'analito' => ['required', 'string', 'min:1', 'max:120'],
            'valor_numerico' => ['nullable', 'numeric', 'required_without:valor_textual', 'prohibits:valor_textual'],
            'valor_textual' => ['nullable', 'string', 'max:10000', 'required_without:valor_numerico', 'prohibits:valor_numerico'],
            'unidad' => ['nullable', 'string', 'max:30'],
            'referencia' => ['nullable', 'string', 'max:120'],
            'anormalidad' => ['required', Rule::in(['normal', 'bajo', 'alto', 'critico', 'no_aplica'])],
            'comentario' => ['nullable', 'string', 'max:5000'],
            'idempotency_key' => ['sometimes', 'string', 'min:8', 'max:100'],
        ];
    }

    public function authorize(): bool
    {
        return true;
    }
}
