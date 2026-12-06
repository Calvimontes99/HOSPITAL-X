<?php

namespace Database\Seeders;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use RuntimeException;

abstract class DemoSeeder extends Seeder
{
    protected function ensureNotProduction(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los seeders de demostración están deshabilitados en producción.');
        }
    }

    protected function demoPassword(): string
    {
        $password = getenv('HOSPITAL_X_DEMO_PASSWORD');

        if (! is_string($password) || strlen($password) < 16) {
            throw new RuntimeException('Define HOSPITAL_X_DEMO_PASSWORD con al menos 16 caracteres antes de sembrar usuarios demo.');
        }

        return $password;
    }

    /**
     * Create or update a deliberately identified demo record without weakening model mass-assignment guards.
     *
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $identity
     * @param  array<string, mixed>  $attributes
     */
    protected function upsertRecord(string $modelClass, array $identity, array $attributes = []): Model
    {
        $record = $modelClass::query()->where($identity)->first() ?? new $modelClass;
        $record->forceFill($identity + $attributes)->save();

        return $record;
    }

    /**
     * Return an existing identified demo record or insert it once.
     *
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $identity
     * @param  array<string, mixed>  $attributes
     */
    protected function firstOrCreateRecord(string $modelClass, array $identity, array $attributes = []): Model
    {
        $record = $modelClass::query()->where($identity)->first();

        if ($record !== null) {
            return $record;
        }

        $record = new $modelClass;
        $record->forceFill($identity + $attributes)->save();

        return $record;
    }
}
