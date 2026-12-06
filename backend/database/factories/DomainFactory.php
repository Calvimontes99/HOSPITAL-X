<?php

namespace Database\Factories;

use App\Domain\Administration\Models\Sede;
use App\Domain\Admissions\Models\EstadoAtencion;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @template TModel of Model
 *
 * @extends Factory<TModel>
 */
abstract class DomainFactory extends Factory
{
    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $attributes
     */
    protected function relatedId(string $modelClass, array $attributes = []): int
    {
        return (int) $modelClass::factory()->create($attributes)->getKey();
    }

    protected function hospitalId(): int
    {
        return $this->relatedId(Sede::class);
    }

    protected function waitingStateId(): int
    {
        $state = EstadoAtencion::query()->where('codigo', 'waiting')->first();

        if ($state === null) {
            $state = new EstadoAtencion;
            $state->forceFill([
                'codigo' => 'waiting',
                'nombre' => 'En espera',
                'terminal' => false,
                'orden' => 1,
            ])->save();
        }

        return (int) $state->getKey();
    }
}
