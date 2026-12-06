<?php

namespace Database\Factories\Domain\Audit\Models;

use App\Domain\Audit\Models\Notificacion;
use Database\Factories\DomainFactory;

/**
 * @extends DomainFactory<Notificacion>
 */
class NotificacionFactory extends DomainFactory
{
    protected $model = Notificacion::class;

    public function definition(): array
    {
        return [
            'hospital_id' => fn () => $this->hospitalId(),
            'creado_por_user_id' => null,
            'tipo_evento' => 'demo.event',
            'titulo' => 'Notificación ficticia',
            'contenido' => 'Mensaje sintético para pruebas.',
            'carga_util' => ['demo' => true],
            'programada_en' => null,
            'creada_en' => now(),
        ];
    }
}
