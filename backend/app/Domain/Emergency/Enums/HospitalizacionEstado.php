<?php

namespace App\Domain\Emergency\Enums;

enum HospitalizacionEstado: string
{
    case Admitida = 'admitida';
    case Alta = 'alta';
    case Cancelada = 'cancelada';
}
