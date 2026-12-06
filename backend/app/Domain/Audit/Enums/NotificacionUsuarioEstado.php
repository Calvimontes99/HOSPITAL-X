<?php

namespace App\Domain\Audit\Enums;

enum NotificacionUsuarioEstado: string
{
    case Pendiente = 'pendiente';
    case Enviada = 'enviada';
    case Entregada = 'entregada';
    case Leida = 'leida';
    case Fallida = 'fallida';
}
