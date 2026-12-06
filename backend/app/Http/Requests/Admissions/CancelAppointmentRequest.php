<?php

namespace App\Http\Requests\Admissions;

use Illuminate\Foundation\Http\FormRequest;

class CancelAppointmentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'motivo_cancelacion' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
