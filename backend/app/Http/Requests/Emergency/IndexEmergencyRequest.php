<?php

namespace App\Http\Requests\Emergency;

use App\Domain\Emergency\Enums\EmergenciaEstado;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexEmergencyRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'estado' => ['nullable', Rule::enum(EmergenciaEstado::class)],
            'servicio_hospitalario_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }
}
