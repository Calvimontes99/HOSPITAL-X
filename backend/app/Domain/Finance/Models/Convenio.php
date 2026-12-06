<?php

namespace App\Domain\Finance\Models;

use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Convenio extends HospitalModel
{
    protected $table = 'convenios';

    protected function casts(): array
    {
        return [
            'vigente_desde' => 'immutable_date',
            'vigente_hasta' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class, 'convenio_id');
    }
}
