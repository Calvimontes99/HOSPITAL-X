<?php

namespace App\Http\Requests\Admissions;

use Illuminate\Foundation\Http\FormRequest;

class WaitingScreenRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'servicio_hospitalario_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
