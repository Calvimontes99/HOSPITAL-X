<?php

namespace App\Domain\Diagnostics\Enums;

enum OrdenImagenEstado: string
{
    case Ordenada = 'ordenada';
    case Programada = 'programada';
    case EnProceso = 'en_proceso';
    case Realizada = 'realizada';
    case Informada = 'informada';
    case Cancelada = 'cancelada';
}
