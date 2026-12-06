<?php

namespace Database\Factories\Domain\Audit\Models;

use App\Domain\Audit\Models\Notificacion;
use App\Domain\Audit\Models\NotificacionUsuario;
use App\Models\User;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<NotificacionUsuario>
 */
class NotificacionUsuarioFactory extends DomainFactory
{
    protected $model = NotificacionUsuario::class;

    public function definition(): array
    {
        return [
            'notificacion_id' => fn () => $this->relatedId(Notificacion::class),
            'user_id' => fn () => $this->relatedId(User::class),
            'canal' => 'portal',
            'estado' => 'pendiente',
            'intentos' => 0,
            'referencia_proveedor' => null,
            'enviada_en' => null,
            'leida_en' => null,
            'error' => null,
        ];
    }
}
