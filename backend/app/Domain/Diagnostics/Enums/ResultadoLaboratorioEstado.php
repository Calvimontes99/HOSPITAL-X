<?php

namespace App\Domain\Diagnostics\Enums;

enum ResultadoLaboratorioEstado: string
{
    case Borrador = 'borrador';
    case Final = 'final';
    case Verificado = 'verificado';
    case Enmendado = 'enmendado';
}
