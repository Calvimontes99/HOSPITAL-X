<?php

namespace App\Domain\Clinical\Models;

use App\Domain\Shared\Models\HospitalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BalanceHidrico extends HospitalModel
{
    protected $table = 'balance_hidrico';

    protected function casts(): array
    {
        return [
            'volumen' => 'decimal:3',
            'ocurrido_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function registro(): BelongsTo
    {
        return $this->belongsTo(RegistroEnfermeria::class, 'registro_enfermeria_id');
    }
}
