<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Container;

use Waffle\Commons\Container\Container;
use Waffle\Commons\Container\Exception\ContainerException;
use WaffleTests\Commons\Container\Helper\ServiceWithDefaultsAroundDependency;
use WaffleTests\Commons\Container\Helper\ServiceWithDependencies;
use WaffleTests\Commons\Container\Helper\ServiceWithoutDependencies;

/**
 * Autowiring injects only objects into class-typed parameters and leaves every defaulted parameter to PHP, so
 * no untyped value travels through the dependency list.
 */
final class AutowireDependencyTypeTest extends AbstractTestCase
{
    public function testANonObjectEntryForAClassTypedParameterIsAContainerError(): void
    {
        $container = new Container();
        $container->set(ServiceWithoutDependencies::class, static fn(): string => 'not an object');

        $this->expectException(ContainerException::class);
        $this->expectExceptionMessage(ServiceWithoutDependencies::class);

        $container->get(ServiceWithDependencies::class);
    }

    public function testDefaultedParametersKeepTheirDefaults(): void
    {
        $service = new Container()->get(ServiceWithDefaultsAroundDependency::class);

        static::assertInstanceOf(ServiceWithDefaultsAroundDependency::class, $service);
        static::assertInstanceOf(ServiceWithoutDependencies::class, $service->service);
        static::assertSame(3, $service->count);
        static::assertSame('default', $service->label);
    }

    public function testAutowireSourceDeclaresNoMixed(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/src/Autowire.php');

        static::assertIsString($source);
        static::assertDoesNotMatchRegularExpression('/\bmixed\b/', $source);
    }
}
