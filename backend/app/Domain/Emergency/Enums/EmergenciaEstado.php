<?php

namespace App\Domain\Emergency\Enums;

enum EmergenciaEstado: string
{
    case Registrado = 'registrado';
    case Triaje = 'triaje';
    case EnEvaluacion = 'en_evaluacion';
    case Admitido = 'admitido';
    case Alta = 'alta';
    case Transferido = 'transferido';
}
