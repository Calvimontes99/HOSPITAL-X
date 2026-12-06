<?php

namespace App\Domain\Pharmacy\Enums;

enum RecetaEstado: string
{
    case Borrador = 'borrador';
    case Firmada = 'firmada';
    case ParcialmenteDispensada = 'parcialmente_dispensada';
    case Dispensada = 'dispensada';
    case Cancelada = 'cancelada';
}
