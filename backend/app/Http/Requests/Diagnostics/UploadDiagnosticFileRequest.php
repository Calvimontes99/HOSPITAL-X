<?php

namespace App\Http\Requests\Diagnostics;

use Illuminate\Foundation\Http\FormRequest;

class UploadDiagnosticFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'archivo' => [
                'required',
                'file',
                'max:20480',
                'mimes:pdf,jpg,jpeg,png,dcm',
                'mimetypes:application/pdf,image/jpeg,image/png,application/dicom',
            ],
        ];
    }
}
