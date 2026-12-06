<?php

namespace App\Domain\Finance\Enums;

enum PagoEstado: string
{
    case Pendiente = 'pendiente';
    case Confirmado = 'confirmado';
    case Reembolsado = 'reembolsado';
    case Anulado = 'anulado';
}
