<?php

namespace App\Domain\Clinical\Enums;

enum TriajeEstado: string
{
    case Pendiente = 'pendiente';
    case Completado = 'completado';
    case Cancelado = 'cancelado';
}
