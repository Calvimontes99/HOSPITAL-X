<?php

namespace App\Domain\Admissions\Models;

use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PantallaDigital extends HospitalModel
{
    protected $table = 'pantallas_digitales';

    protected function casts(): array
    {
        return [
            'configuracion' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function colas(): BelongsToMany
    {
        return $this->belongsToMany(ColaAtencion::class, 'pantallas_servicios', 'pantalla_digital_id', 'cola_atencion_id')
            ->using(PantallaServicio::class)
            ->withPivot('hospital_id');
    }

    public function llamados(): HasMany
    {
        return $this->hasMany(TurnoLlamado::class, 'pantalla_digital_id');
    }
}
