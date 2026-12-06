<?php

namespace App\Domain\Diagnostics\Enums;

enum ResultadoImagenEstado: string
{
    case Borrador = 'borrador';
    case Firmado = 'firmado';
    case Enmendado = 'enmendado';
}
