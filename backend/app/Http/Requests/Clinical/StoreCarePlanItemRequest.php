<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class StoreCarePlanItemRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'tipo' => ['required', 'string', 'max:40'],
            'objetivo' => ['required', 'string', 'max:5000'],
            'intervencion' => ['nullable', 'string', 'max:5000'],
            'programado_en' => ['nullable', 'date'],
        ];
    }
}
