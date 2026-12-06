<?php

namespace App\Domain\Audit\Models;

use App\Domain\Audit\Enums\NotificacionUsuarioEstado;
use App\Domain\Shared\Models\DomainModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificacionUsuario extends DomainModel
{
    protected $table = 'notificaciones_usuarios';

    protected $hidden = ['referencia_proveedor', 'error'];

    protected function casts(): array
    {
        return [
            'estado' => NotificacionUsuarioEstado::class,
            'intentos' => 'integer',
            'enviada_en' => 'immutable_datetime',
            'leida_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function notificacion(): BelongsTo
    {
        return $this->belongsTo(Notificacion::class, 'notificacion_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
