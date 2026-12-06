<?php

namespace App\Domain\PatientRegistry\Enums;

enum PacienteEstado: string
{
    case Activo = 'activo';
    case Inactivo = 'inactivo';
    case Fallecido = 'fallecido';
    case Fusionado = 'fusionado';
}
