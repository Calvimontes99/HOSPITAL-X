<?php

namespace App\Domain\Admissions\Enums;

enum FichaEstado: string
{
    case Emitida = 'emitida';
    case EnAtencion = 'en_atencion';
    case Completada = 'completada';
    case Cancelada = 'cancelada';
    case Ausente = 'ausente';
}
