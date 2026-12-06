<?php

namespace App\Domain\PatientRegistry\Models;

use App\Domain\Admissions\Models\Cita;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Audit\Models\AccesoHistorialLog;
use App\Domain\Diagnostics\Models\ArchivoMedico;
use App\Domain\Finance\Models\Factura;
use App\Domain\PatientRegistry\Enums\PacienteEstado;
use App\Domain\Shared\Models\DomainModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Paciente extends DomainModel
{
    protected $table = 'pacientes';

    protected function casts(): array
    {
        return [
            'estado' => PacienteEstado::class,
            'fecha_nacimiento' => 'immutable_date',
            'fallecido_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function usuarioPortal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(PacienteDocumento::class, 'paciente_id');
    }

    public function contactos(): HasMany
    {
        return $this->hasMany(PacienteContacto::class, 'paciente_id');
    }

    public function responsables(): HasMany
    {
        return $this->hasMany(PacienteResponsable::class, 'paciente_id');
    }

    public function historiasComoResponsable(): HasMany
    {
        return $this->hasMany(PacienteResponsable::class, 'paciente_relacionado_id');
    }

    public function identificacionesTemporales(): HasMany
    {
        return $this->hasMany(PacienteIdentificacionTemporal::class, 'paciente_id');
    }

    public function identidadesTemporalesResueltas(): HasMany
    {
        return $this->hasMany(PacienteIdentificacionTemporal::class, 'resuelto_a_paciente_id');
    }

    public function alertas(): HasMany
    {
        return $this->hasMany(PacienteAlerta::class, 'paciente_id');
    }

    public function historiaClinica(): HasOne
    {
        return $this->hasOne(HistoriaClinica::class, 'paciente_id');
    }

    public function fusionadoEn(): BelongsTo
    {
        return $this->belongsTo(self::class, 'fusionado_en_paciente_id');
    }

    public function pacientesFusionados(): HasMany
    {
        return $this->hasMany(self::class, 'fusionado_en_paciente_id');
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'paciente_id');
    }

    public function episodios(): HasMany
    {
        return $this->hasMany(EpisodioClinico::class, 'paciente_id');
    }

    public function archivosMedicos(): HasMany
    {
        return $this->hasMany(ArchivoMedico::class, 'paciente_id');
    }

    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class, 'paciente_id');
    }

    public function accesosHistoriaClinica(): HasMany
    {
        return $this->hasMany(AccesoHistorialLog::class, 'paciente_id');
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $pattern = '%'.trim($term).'%';

        return $query->where(function (Builder $search) use ($pattern): void {
            $search->where('codigo_paciente', 'ilike', $pattern)
                ->orWhere('nombres', 'ilike', $pattern)
                ->orWhere('apellidos', 'ilike', $pattern)
                ->orWhereHas('documentos', function (Builder $documents) use ($pattern): void {
                    $documents->where('activo', true)
                        ->where('numero_normalizado', 'ilike', $pattern);
                });
        });
    }
}
