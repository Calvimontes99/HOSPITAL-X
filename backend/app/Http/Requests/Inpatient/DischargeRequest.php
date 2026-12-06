<?php

namespace App\Http\Requests\Inpatient;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DischargeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'destino' => ['required', Rule::in(['domicilio', 'referencia', 'transferencia', 'defuncion', 'otro'])],
            'instrucciones' => ['required', 'string', 'min:3', 'max:10000'],
        ];
    }
}
