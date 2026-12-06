<?php

namespace App\Domain\Clinical\Enums;

enum ProtocoloTriajeEstado: string
{
    case Borrador = 'borrador';
    case Activo = 'activo';
    case Retirado = 'retirado';
}
