<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class StoreClinicalAmendmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'min:5', 'max:2000'],
            'contenido' => ['required', 'string', 'max:50000'],
            'soap_subjetivo' => ['nullable', 'string', 'min:1', 'max:20000', 'required_with:soap_objetivo,soap_evaluacion,soap_plan'],
            'soap_objetivo' => ['nullable', 'string', 'min:1', 'max:20000', 'required_with:soap_subjetivo,soap_evaluacion,soap_plan'],
            'soap_evaluacion' => ['nullable', 'string', 'min:1', 'max:20000', 'required_with:soap_subjetivo,soap_objetivo,soap_plan'],
            'soap_plan' => ['nullable', 'string', 'min:1', 'max:20000', 'required_with:soap_subjetivo,soap_objetivo,soap_evaluacion'],
        ];
    }
}
