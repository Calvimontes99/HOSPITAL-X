<?php

namespace App\Http\Requests\Diagnostics;

use Illuminate\Foundation\Http\FormRequest;

class AmendImagingReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'hallazgos' => ['required', 'string', 'min:1', 'max:30000'],
            'impresion_diagnostica' => ['required', 'string', 'min:1', 'max:10000'],
            'motivo_enmienda' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }
}
