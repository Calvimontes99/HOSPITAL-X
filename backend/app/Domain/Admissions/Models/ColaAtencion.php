<?php

namespace App\Domain\Admissions\Models;

use App\Domain\Administration\Models\ServicioHospitalario;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ColaAtencion extends HospitalModel
{
    protected $table = 'colas_atencion';

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(ServicioHospitalario::class, 'servicio_hospitalario_id');
    }

    public function turnos(): HasMany
    {
        return $this->hasMany(Turno::class, 'cola_atencion_id');
    }

    public function configuracion(): HasOne
    {
        return $this->hasOne(ConfiguracionTurno::class, 'cola_atencion_id');
    }

    public function pantallas(): BelongsToMany
    {
        return $this->belongsToMany(PantallaDigital::class, 'pantallas_servicios', 'cola_atencion_id', 'pantalla_digital_id')
            ->using(PantallaServicio::class)
            ->withPivot('hospital_id');
    }
}
