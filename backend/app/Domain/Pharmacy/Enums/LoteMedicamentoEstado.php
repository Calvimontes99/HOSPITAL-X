<?php

namespace App\Domain\Pharmacy\Enums;

enum LoteMedicamentoEstado: string
{
    case Disponible = 'disponible';
    case Bloqueado = 'bloqueado';
    case Vencido = 'vencido';
    case Agotado = 'agotado';
}
