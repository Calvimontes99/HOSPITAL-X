<?php

namespace App\Domain\Admissions\Models;

use App\Domain\Administration\Models\Sede;
use App\Domain\Shared\Models\DomainPivot;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PantallaServicio extends DomainPivot
{
    protected $table = 'pantallas_servicios';

    public $incrementing = false;

    public function pantalla(): BelongsTo
    {
        return $this->belongsTo(PantallaDigital::class, 'pantalla_digital_id');
    }

    public function cola(): BelongsTo
    {
        return $this->belongsTo(ColaAtencion::class, 'cola_atencion_id');
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'hospital_id');
    }
}
