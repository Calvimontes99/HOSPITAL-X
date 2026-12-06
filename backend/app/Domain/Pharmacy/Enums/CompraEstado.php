<?php

namespace App\Domain\Pharmacy\Enums;

enum CompraEstado: string
{
    case Borrador = 'borrador';
    case Ordenada = 'ordenada';
    case RecepcionParcial = 'recepcion_parcial';
    case Recibida = 'recibida';
    case Cancelada = 'cancelada';
}
