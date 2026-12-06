<?php

namespace App\Domain\Admissions\Enums;

enum CitaEstado: string
{
    case Programada = 'programada';
    case Confirmada = 'confirmada';
    case Registrada = 'registrada';
    case Completada = 'completada';
    case Cancelada = 'cancelada';
    case Ausente = 'ausente';
}
