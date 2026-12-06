<?php

namespace App\Domain\Diagnostics\Enums;

enum MuestraLaboratorioEstado: string
{
    case Pendiente = 'pendiente';
    case Recolectada = 'recolectada';
    case Recibida = 'recibida';
    case Rechazada = 'rechazada';
    case Procesada = 'procesada';
}
