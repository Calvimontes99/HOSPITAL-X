<?php

namespace App\Http\Requests\Inpatient;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideInpatientRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['aceptado', 'rechazado'])],
            'motivo_decision' => ['required_if:decision,rechazado', 'nullable', 'string', 'min:3', 'max:2000'],
        ];
    }
}
