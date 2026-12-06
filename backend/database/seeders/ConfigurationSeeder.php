<?php

namespace Database\Seeders;

use App\Domain\Admissions\Models\EstadoAtencion;

class ConfigurationSeeder extends DemoSeeder
{
    public function run(): void
    {
        $this->ensureNotProduction();

        foreach ([
            ['codigo' => 'waiting', 'nombre' => 'En espera', 'terminal' => false, 'orden' => 1],
            ['codigo' => 'called', 'nombre' => 'Llamado', 'terminal' => false, 'orden' => 2],
            ['codigo' => 'in_service', 'nombre' => 'En atención', 'terminal' => false, 'orden' => 3],
            ['codigo' => 'completed', 'nombre' => 'Completado', 'terminal' => true, 'orden' => 4],
            ['codigo' => 'cancelled', 'nombre' => 'Cancelado', 'terminal' => true, 'orden' => 5],
            ['codigo' => 'no_show', 'nombre' => 'Ausente', 'terminal' => true, 'orden' => 6],
        ] as $state) {
            $this->upsertRecord(EstadoAtencion::class, ['codigo' => $state['codigo']], $state);
        }
    }
}
