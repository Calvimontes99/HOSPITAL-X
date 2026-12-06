<?php

namespace App\Domain\Emergency\Enums;

enum EmergenciaEvaluacionPrioridad: string
{
    case Inmediata = 'inmediata';
    case MuyUrgente = 'muy_urgente';
    case Urgente = 'urgente';
    case MenosUrgente = 'menos_urgente';
    case NoUrgente = 'no_urgente';
}
