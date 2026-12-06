<?php

namespace App\Http\Requests\Admissions;

use Illuminate\Foundation\Http\FormRequest;

class CallTurnRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'consultorio_id' => ['nullable', 'integer'],
        ];
    }
}
