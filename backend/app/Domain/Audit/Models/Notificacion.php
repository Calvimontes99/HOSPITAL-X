<?php

namespace App\Domain\Audit\Models;

use App\Domain\Shared\Models\HospitalModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Notificacion extends HospitalModel
{
    protected $table = 'notificaciones';

    protected $hidden = ['carga_util'];

    protected function casts(): array
    {
        return [
            'carga_util' => 'array',
            'programada_en' => 'immutable_datetime',
            'creada_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function creadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_user_id');
    }

    public function destinatarios(): HasMany
    {
        return $this->hasMany(NotificacionUsuario::class, 'notificacion_id');
    }
}
