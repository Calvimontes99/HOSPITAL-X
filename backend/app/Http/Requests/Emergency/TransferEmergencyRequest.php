<?php

namespace App\Http\Requests\Emergency;

use Illuminate\Foundation\Http\FormRequest;

class TransferEmergencyRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'servicio_destino_id' => ['required', 'integer'],
            'motivo' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }
}
