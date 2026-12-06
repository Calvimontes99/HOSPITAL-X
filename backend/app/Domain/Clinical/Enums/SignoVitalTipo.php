<?php

namespace App\Domain\Clinical\Enums;

enum SignoVitalTipo: string
{
    case PresionSistolica = 'presion_sistolica';
    case PresionDiastolica = 'presion_diastolica';
    case FrecuenciaCardiaca = 'frecuencia_cardiaca';
    case FrecuenciaRespiratoria = 'frecuencia_respiratoria';
    case Temperatura = 'temperatura';
    case SaturacionOxigeno = 'saturacion_oxigeno';
    case Peso = 'peso';
    case Talla = 'talla';
    case Glucosa = 'glucosa';
    case Dolor = 'dolor';
}
