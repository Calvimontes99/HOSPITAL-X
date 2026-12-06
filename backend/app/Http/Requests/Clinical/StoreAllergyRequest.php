<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAllergyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'sustancia' => ['required', 'string', 'min:2', 'max:255'],
            'reaccion' => ['nullable', 'string', 'max:2000'],
            'severidad' => ['sometimes', Rule::in(['leve', 'moderada', 'grave', 'desconocida'])],
            'observaciones' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
