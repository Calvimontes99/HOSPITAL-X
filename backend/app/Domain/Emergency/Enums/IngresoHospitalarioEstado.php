<?php

namespace App\Domain\Emergency\Enums;

enum IngresoHospitalarioEstado: string
{
    case Solicitado = 'solicitado';
    case Aceptado = 'aceptado';
    case Rechazado = 'rechazado';
    case Cancelado = 'cancelado';
}
