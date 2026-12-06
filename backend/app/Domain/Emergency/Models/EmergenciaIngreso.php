<?php

namespace App\Domain\Emergency\Models;

use App\Domain\Administration\Models\PersonalHospitalario;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Emergency\Enums\EmergenciaEstado;
use App\Domain\PatientRegistry\Models\PacienteIdentificacionTemporal;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EmergenciaIngreso extends HospitalModel
{
    protected $table = 'emergencias_ingresos';

    protected function casts(): array
    {
        return [
            'estado' => EmergenciaEstado::class,
            'llegada_en' => 'immutable_datetime',
            'registrado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function episodio(): BelongsTo
    {
        return $this->belongsTo(EpisodioClinico::class, 'episodio_clinico_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_user_id');
    }

    public function servicioResponsable(): BelongsTo
    {
        return $this->belongsTo(ServicioHospitalario::class, 'servicio_hospitalario_id');
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(PersonalHospitalario::class, 'responsable_personal_hospitalario_id');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(EmergenciaEvento::class, 'emergencia_ingreso_id')->orderBy('ocurrido_en');
    }

    public function evaluaciones(): HasMany
    {
        return $this->hasMany(EmergenciaEvaluacion::class, 'emergencia_ingreso_id');
    }

    public function identificacionTemporal(): HasOne
    {
        return $this->hasOne(PacienteIdentificacionTemporal::class, 'emergencia_ingreso_id');
    }
}
