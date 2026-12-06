<?php

namespace App\Domain\Emergency\Models;

use App\Domain\Administration\Models\Medico;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Emergency\Enums\IngresoHospitalarioEstado;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class IngresoHospitalario extends HospitalModel
{
    protected $table = 'ingresos_hospitalarios';

    protected function casts(): array
    {
        return [
            'estado' => IngresoHospitalarioEstado::class,
            'solicitado_en' => 'immutable_datetime',
            'decidido_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function episodio(): BelongsTo
    {
        return $this->belongsTo(EpisodioClinico::class, 'episodio_clinico_id');
    }

    public function evaluacionEmergencia(): BelongsTo
    {
        return $this->belongsTo(EmergenciaEvaluacion::class, 'evaluacion_emergencia_id');
    }

    public function solicitadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitado_por_user_id');
    }

    public function medicoSolicitante(): BelongsTo
    {
        return $this->belongsTo(Medico::class, 'solicitado_por_medico_id');
    }

    public function servicioSolicitado(): BelongsTo
    {
        return $this->belongsTo(ServicioHospitalario::class, 'servicio_solicitado_id');
    }

    public function decididoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decidido_por_user_id');
    }

    public function hospitalizacion(): HasOne
    {
        return $this->hasOne(Hospitalizacion::class, 'ingreso_hospitalario_id');
    }
}
