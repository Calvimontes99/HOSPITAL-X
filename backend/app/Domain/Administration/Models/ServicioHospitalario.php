<?php

namespace App\Domain\Administration\Models;

use App\Domain\Admissions\Models\Cita;
use App\Domain\Admissions\Models\ColaAtencion;
use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Finance\Models\ServicioTarifa;
use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServicioHospitalario extends HospitalModel
{
    protected $table = 'servicios_hospitalarios';

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class, 'departamento_id');
    }

    public function consultorios(): HasMany
    {
        return $this->hasMany(Consultorio::class, 'servicio_hospitalario_id');
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'servicio_hospitalario_id');
    }

    public function consultas(): HasMany
    {
        return $this->hasMany(ConsultaMedica::class, 'servicio_hospitalario_id');
    }

    public function colas(): HasMany
    {
        return $this->hasMany(ColaAtencion::class, 'servicio_hospitalario_id');
    }

    public function horarios(): HasMany
    {
        return $this->hasMany(HorarioAtencion::class, 'servicio_hospitalario_id');
    }

    public function tarifas(): HasMany
    {
        return $this->hasMany(ServicioTarifa::class, 'servicio_hospitalario_id');
    }
}
