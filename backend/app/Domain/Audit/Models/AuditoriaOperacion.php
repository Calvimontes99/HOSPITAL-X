<?php

namespace App\Domain\Audit\Models;

use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditoriaOperacion extends HospitalModel
{
    protected $table = 'auditoria_operaciones';

    protected $hidden = ['estado_anterior', 'estado_nuevo', 'ip_address', 'user_agent'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'estado_anterior' => 'array',
            'estado_nuevo' => 'array',
            'ocurrido_en' => 'immutable_datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
