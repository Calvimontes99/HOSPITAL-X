<?php

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Caja extends HospitalModel
{
    protected $table = 'cajas';

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoCaja::class, 'caja_id');
    }
}
