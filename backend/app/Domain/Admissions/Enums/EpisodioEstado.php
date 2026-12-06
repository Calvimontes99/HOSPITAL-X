<?php

namespace App\Domain\Admissions\Enums;

enum EpisodioEstado: string
{
    case Abierto = 'abierto';
    case Completado = 'completado';
    case Cancelado = 'cancelado';
}
