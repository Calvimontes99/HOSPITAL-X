<?php

namespace App\Domain\Admissions\Models;

use App\Domain\Admissions\Enums\EpisodioEstado;
use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Clinical\Models\Diagnostico;
use App\Domain\Clinical\Models\PlanCuidados;
use App\Domain\Clinical\Models\RegistroEnfermeria;
use App\Domain\Clinical\Models\Triaje;
use App\Domain\Diagnostics\Models\ArchivoMedico;
use App\Domain\Diagnostics\Models\OrdenMedica;
use App\Domain\Emergency\Models\EmergenciaIngreso;
use App\Domain\Emergency\Models\Hospitalizacion;
use App\Domain\Emergency\Models\IngresoHospitalario;
use App\Domain\Finance\Models\Factura;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EpisodioClinico extends HospitalModel
{
    protected $table = 'episodios_clinicos';

    protected function casts(): array
    {
        return [
            'estado' => EpisodioEstado::class,
            'iniciado_en' => 'immutable_datetime',
            'cerrado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id');
    }

    public function cita(): BelongsTo
    {
        return $this->belongsTo(Cita::class, 'cita_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_user_id');
    }

    public function ficha(): HasOne
    {
        return $this->hasOne(Ficha::class, 'episodio_clinico_id');
    }

    public function triajes(): HasMany
    {
        return $this->hasMany(Triaje::class, 'episodio_clinico_id');
    }

    public function registrosEnfermeria(): HasMany
    {
        return $this->hasMany(RegistroEnfermeria::class, 'episodio_clinico_id');
    }

    public function planesCuidados(): HasMany
    {
        return $this->hasMany(PlanCuidados::class, 'episodio_clinico_id');
    }

    public function consultas(): HasMany
    {
        return $this->hasMany(ConsultaMedica::class, 'episodio_clinico_id');
    }

    public function diagnosticos(): HasMany
    {
        return $this->hasMany(Diagnostico::class, 'episodio_clinico_id');
    }

    public function ordenesMedicas(): HasMany
    {
        return $this->hasMany(OrdenMedica::class, 'episodio_clinico_id');
    }

    public function emergencia(): HasOne
    {
        return $this->hasOne(EmergenciaIngreso::class, 'episodio_clinico_id');
    }

    public function ingresosHospitalarios(): HasMany
    {
        return $this->hasMany(IngresoHospitalario::class, 'episodio_clinico_id');
    }

    public function hospitalizaciones(): HasMany
    {
        return $this->hasMany(Hospitalizacion::class, 'episodio_clinico_id');
    }

    public function archivosMedicos(): HasMany
    {
        return $this->hasMany(ArchivoMedico::class, 'episodio_clinico_id');
    }

    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class, 'episodio_clinico_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('estado', EpisodioEstado::Abierto->value);
    }
}
