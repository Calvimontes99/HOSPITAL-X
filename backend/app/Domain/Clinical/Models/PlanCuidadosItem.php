<?php

namespace App\Domain\Clinical\Models;

use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanCuidadosItem extends HospitalModel
{
    protected $table = 'planes_cuidados_items';

    protected function casts(): array
    {
        return [
            'programado_en' => 'immutable_datetime',
            'completado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanCuidados::class, 'plan_cuidados_id');
    }
}
