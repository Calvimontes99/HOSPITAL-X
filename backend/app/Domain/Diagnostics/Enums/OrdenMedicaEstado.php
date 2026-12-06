<?php

namespace App\Domain\Diagnostics\Enums;

enum OrdenMedicaEstado: string
{
    case Borrador = 'borrador';
    case Ordenada = 'ordenada';
    case EnProceso = 'en_proceso';
    case Completada = 'completada';
    case Cancelada = 'cancelada';
}
