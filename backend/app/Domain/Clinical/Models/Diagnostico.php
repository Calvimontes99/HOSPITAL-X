<?php

namespace App\Domain\Clinical\Models;

use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\PatientRegistry\Models\CatalogoDiagnostico;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Diagnostico extends HospitalModel
{
    protected $table = 'diagnosticos';

    protected function casts(): array
    {
        return [
            'es_principal' => 'boolean',
            'registrado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function episodio(): BelongsTo
    {
        return $this->belongsTo(EpisodioClinico::class, 'episodio_clinico_id');
    }

    public function consulta(): BelongsTo
    {
        return $this->belongsTo(ConsultaMedica::class, 'consulta_medica_id');
    }

    public function catalogo(): BelongsTo
    {
        return $this->belongsTo(CatalogoDiagnostico::class, 'catalogo_diagnostico_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_user_id');
    }

    public function tratamientos(): HasMany
    {
        return $this->hasMany(Tratamiento::class, 'diagnostico_id');
    }
}
