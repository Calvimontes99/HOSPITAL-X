<?php

namespace App\Domain\Pharmacy\Enums;

enum AdministracionMedicamentoEstado: string
{
    case Administrado = 'administrado';
    case Omitido = 'omitido';
    case Rechazado = 'rechazado';
    case Suspendido = 'suspendido';
}
