<?php

namespace App\Domain\Emergency\Models;

use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Emergency\Enums\HospitalizacionEstado;
use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Hospitalizacion extends HospitalModel
{
    protected $table = 'hospitalizaciones';

    protected function casts(): array
    {
        return [
            'estado' => HospitalizacionEstado::class,
            'admitido_en' => 'immutable_datetime',
            'alta_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function ingreso(): BelongsTo
    {
        return $this->belongsTo(IngresoHospitalario::class, 'ingreso_hospitalario_id');
    }

    public function episodio(): BelongsTo
    {
        return $this->belongsTo(EpisodioClinico::class, 'episodio_clinico_id');
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(ServicioHospitalario::class, 'servicio_hospitalario_id');
    }

    public function admitidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admitido_por_user_id');
    }

    public function asignacionesCama(): HasMany
    {
        return $this->hasMany(AsignacionCama::class, 'hospitalizacion_id');
    }

    public function asignacionActiva(): HasOne
    {
        return $this->hasOne(AsignacionCama::class, 'hospitalizacion_id')->whereNull('liberada_en');
    }

    public function traslados(): HasMany
    {
        return $this->hasMany(TrasladoHospitalario::class, 'hospitalizacion_id');
    }

    public function alta(): HasOne
    {
        return $this->hasOne(AltaHospitalaria::class, 'hospitalizacion_id');
    }
}
