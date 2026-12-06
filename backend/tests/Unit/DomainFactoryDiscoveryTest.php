<?php

namespace Tests\Unit;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

class DomainFactoryDiscoveryTest extends TestCase
{
    #[Test]
    public function all_domain_factories_are_discoverable_from_their_models(): void
    {
        $factoryRoot = database_path('factories');
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($factoryRoot.'/Domain', RecursiveDirectoryIterator::SKIP_DOTS)
        );
        $factoryCount = 0;

        foreach ($iterator as $file) {
            if (! $file instanceof SplFileInfo || ! $file->isFile() || ! str_ends_with($file->getFilename(), 'Factory.php')) {
                continue;
            }

            $relativePath = substr($file->getPathname(), strlen($factoryRoot) + 1, -4);
            $factoryClass = 'Database\\Factories\\'.str_replace(['/', '\\'], '\\', $relativePath);
            $factory = $factoryClass::new();
            $model = $factory->newModel();

            $this->assertInstanceOf(Factory::class, $model::factory(), $factoryClass);
            $this->assertSame($factoryClass, get_class($model::factory()), $factoryClass);
            $factoryCount++;
        }

        $this->assertGreaterThan(0, $factoryCount);
        $this->assertInstanceOf(Factory::class, User::factory());
    }

    #[Test]
    public function user_factory_does_not_use_a_repository_default_password(): void
    {
        $password = User::factory()->raw()['password'];

        $this->assertNotSame('password', $password);
    }
}
