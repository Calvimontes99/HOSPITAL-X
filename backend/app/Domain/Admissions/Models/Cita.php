<?php

namespace App\Domain\Admissions\Models;

use App\Domain\Administration\Models\Especialidad;
use App\Domain\Administration\Models\HorarioAtencion;
use App\Domain\Administration\Models\Medico;
use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Enums\CitaEstado;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Cita extends HospitalModel
{
    protected $table = 'citas';

    protected function casts(): array
    {
        return [
            'estado' => CitaEstado::class,
            'inicia_en' => 'immutable_datetime',
            'termina_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id');
    }

    public function medico(): BelongsTo
    {
        return $this->belongsTo(Medico::class, 'medico_id');
    }

    public function especialidad(): BelongsTo
    {
        return $this->belongsTo(Especialidad::class, 'especialidad_id');
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(ServicioHospitalario::class, 'servicio_hospitalario_id');
    }

    public function horario(): BelongsTo
    {
        return $this->belongsTo(HorarioAtencion::class, 'horario_atencion_id');
    }

    public function registradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_user_id');
    }

    public function episodio(): HasOne
    {
        return $this->hasOne(EpisodioClinico::class, 'cita_id');
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->whereIn('estado', [CitaEstado::Programada->value, CitaEstado::Confirmada->value])
            ->where('inicia_en', '>=', now());
    }
}
