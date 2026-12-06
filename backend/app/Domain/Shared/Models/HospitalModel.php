<?php

namespace App\Domain\Shared\Models;

use App\Domain\Administration\Models\Sede;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

abstract class HospitalModel extends DomainModel
{
    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'hospital_id');
    }

    public function scopeForHospital(Builder $query, int $hospitalId): Builder
    {
        return $query->where($query->getModel()->qualifyColumn('hospital_id'), $hospitalId);
    }
}
