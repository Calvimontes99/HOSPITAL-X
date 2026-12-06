<?php

namespace App\Http\Requests\Diagnostics;

use Illuminate\Foundation\Http\FormRequest;

class StoreLaboratorySampleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tipo_muestra' => ['required', 'string', 'min:2', 'max:80'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:100'],
        ];
    }
}
