<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDiagnosticOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'prioridad' => ['sometimes', Rule::in(['rutina', 'urgente', 'stat'])],
            'indicaciones' => ['nullable', 'string', 'max:10000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.estudio_id' => ['required', 'integer', 'min:1'],
            'items.*.indicaciones' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
