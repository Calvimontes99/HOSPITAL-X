<?php

namespace App\Domain\Emergency\Enums;

enum TrasladoHospitalarioEstado: string
{
    case Solicitado = 'solicitado';
    case Aceptado = 'aceptado';
    case Completado = 'completado';
    case Cancelado = 'cancelado';
}
