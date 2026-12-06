<?php

namespace Tests\Unit;

use Database\Seeders\DatabaseSeeder;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class DatabaseSeederSafetyTest extends TestCase
{
    #[Test]
    public function demo_seeders_are_blocked_in_production(): void
    {
        $environment = $this->app->environment();

        try {
            $this->app->detectEnvironment(fn () => 'production');

            try {
                (new DatabaseSeeder)->run();
                $this->fail('The demo seeder must not run in production.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('deshabilitados en producción', $exception->getMessage());
            }
        } finally {
            $this->app->detectEnvironment(fn () => $environment);
        }
    }
}
