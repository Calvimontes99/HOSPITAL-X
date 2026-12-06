<?php

namespace App\Domain\Emergency\Models;

use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmergenciaEvento extends HospitalModel
{
    protected $table = 'emergencias_eventos';

    protected function casts(): array
    {
        return [
            'detalles' => 'array',
            'ocurrido_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function ingreso(): BelongsTo
    {
        return $this->belongsTo(EmergenciaIngreso::class, 'emergencia_ingreso_id');
    }

    public function servicioOrigen(): BelongsTo
    {
        return $this->belongsTo(ServicioHospitalario::class, 'servicio_origen_id');
    }

    public function servicioDestino(): BelongsTo
    {
        return $this->belongsTo(ServicioHospitalario::class, 'servicio_destino_id');
    }

    public function responsableAnterior(): BelongsTo
    {
        return $this->belongsTo(PersonalHospitalario::class, 'responsable_anterior_id');
    }

    public function responsableNuevo(): BelongsTo
    {
        return $this->belongsTo(PersonalHospitalario::class, 'responsable_nuevo_id');
    }

    public function realizadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'realizado_por_user_id');
    }
}
