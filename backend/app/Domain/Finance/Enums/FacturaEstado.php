<?php

namespace App\Domain\Finance\Enums;

enum FacturaEstado: string
{
    case Borrador = 'borrador';
    case Emitida = 'emitida';
    case ParcialmentePagada = 'parcialmente_pagada';
    case Pagada = 'pagada';
    case Anulada = 'anulada';
}
