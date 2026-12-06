<?php

namespace App\Domain\Pharmacy\Enums;

enum DispensacionEstado: string
{
    case Iniciada = 'iniciada';
    case Parcial = 'parcial';
    case Completada = 'completada';
    case Cancelada = 'cancelada';
}
