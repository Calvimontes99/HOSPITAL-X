<?php

namespace App\Domain\Diagnostics\Enums;

enum OrdenLaboratorioEstado: string
{
    case Ordenada = 'ordenada';
    case PendienteMuestra = 'pendiente_muestra';
    case Recolectada = 'recolectada';
    case EnProceso = 'en_proceso';
    case Resultada = 'resultada';
    case Verificada = 'verificada';
    case Cancelada = 'cancelada';
}
