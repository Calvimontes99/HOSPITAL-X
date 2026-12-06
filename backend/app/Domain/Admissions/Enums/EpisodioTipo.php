<?php

namespace App\Domain\Admissions\Enums;

enum EpisodioTipo: string
{
    case Ambulatorio = 'ambulatorio';
    case Emergencia = 'emergencia';
    case Internacion = 'internacion';
    case Procedimiento = 'procedimiento';
    case Otro = 'otro';
}
