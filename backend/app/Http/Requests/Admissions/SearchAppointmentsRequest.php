<?php

namespace App\Http\Requests\Admissions;

use App\Domain\Admissions\Enums\CitaEstado;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchAppointmentsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'paciente_id' => ['nullable', 'integer'],
            'medico_id' => ['nullable', 'integer'],
            'estado' => ['nullable', Rule::enum(CitaEstado::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
