<?php

namespace App\Http\Requests\Diagnostics;

use Illuminate\Foundation\Http\FormRequest;

class ReceiveImagingOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'modalidad' => ['required', 'string', 'min:2', 'max:60'],
            'region_anatomica' => ['nullable', 'string', 'max:120'],
        ];
    }
}
