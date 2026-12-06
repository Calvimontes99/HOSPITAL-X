<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class ClinicalAlertsRequest extends FormRequest
{
    public function rules(): array
    {
        return ['episodio_id' => ['nullable', 'integer']];
    }
}
