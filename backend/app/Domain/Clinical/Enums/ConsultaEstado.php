<?php

namespace App\Domain\Clinical\Enums;

enum ConsultaEstado: string
{
    case EnCurso = 'en_curso';
    case Completada = 'completada';
    case Cancelada = 'cancelada';
}
