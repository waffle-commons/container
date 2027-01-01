<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Container;

use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Waffle\Commons\Container\Container;
use Waffle\Commons\Container\Exception\ContainerException;
use Waffle\Commons\Container\Exception\NotFoundException;
use WaffleTests\Commons\Container\Helper\ServiceWithDefaultParam;
use WaffleTests\Commons\Container\Helper\ServiceWithDependencies;
use WaffleTests\Commons\Container\Helper\ServiceWithNullableParam;
use WaffleTests\Commons\Container\Helper\ServiceWithoutDependencies;
use WaffleTests\Commons\Container\Helper\ServiceWithUnresolvableParam;

// Local helper for uninstantiable class test
abstract class AbstractHelperClass {}

class ContainerTest extends TestCase
{
    private Container $container;

    #[\Override]
    protected function setUp(): void
    {
        $this->container = new Container();
    }

    public function testImplementsPsrInterface(): void
    {
        static::assertInstanceOf(ContainerInterface::class, $this->container);
    }

    public function testSetAndGetSimpleService(): void
    {
        $service = new \stdClass();
        $this->container->set('my_service', $service);

        static::assertSame($service, $this->container->get('my_service'));
    }

    public function testHasReturnsTrueForExistingService(): void
    {
        $this->container->set('my_service', new \stdClass());
        static::assertTrue($this->container->has('my_service'));
    }

    public function testHasReturnsFalseForMissingService(): void
    {
        static::assertFalse($this->container->has('non_existent_service'));
    }

    public function testGetThrowsNotFoundException(): void
    {
        $this->expectException(NotFoundException::class);
        $this->container->get('non_existent_service');
    }

    public function testAutowiringSimpleClass(): void
    {
        // Teste l'instanciation d'une classe sans constructeur
        $instance = $this->container->get(\stdClass::class);
        static::assertInstanceOf(\stdClass::class, $instance);
    }

    public function testAutowiringResolvesDependenciesRecursively(): void
    {
        // Teste resolveDependencies() avec une vraie classe
        $instance = $this->container->get(ServiceWithDependencies::class);

        static::assertInstanceOf(ServiceWithDependencies::class, $instance);
        static::assertInstanceOf(ServiceWithoutDependencies::class, $instance->service);
    }

    public function testAutowiringUsesDefaultValues(): void
    {
        // Teste la branche "isDefaultValueAvailable" de resolveDependencies
        $instance = $this->container->get(ServiceWithDefaultParam::class);

        static::assertInstanceOf(ServiceWithDefaultParam::class, $instance);
        static::assertSame(42, $instance->value);
    }

    public function testAutowiringHandlesNullableDependencies(): void
    {
        // Teste la branche "allowsNull" + catch NotFoundException de resolveDependencies
        // L'interface ContainerInterface n'est pas définie dans le conteneur, donc get() lance NotFoundException.
        // Mais comme le paramètre est nullable, le conteneur doit injecter null.
        $instance = $this->container->get(ServiceWithNullableParam::class);

        static::assertInstanceOf(ServiceWithNullableParam::class, $instance);
        static::assertNull($instance->container);
    }

    public function testAutowiringHandlesNullableDependenciesWithoutDefault(): void
    {
        // This targets the specific branch where allowsNull() is true BUT no default value exists.
        // The dependency (UnboundInterface) is missing, so it catches NotFoundException.
        // Then it checks allowsNull() -> true.
        // Injects null.
        $instance = $this->container->get(ServiceWithNullableParamNoDefault::class);

        static::assertInstanceOf(ServiceWithNullableParamNoDefault::class, $instance);
        static::assertNull($instance->dependency);
    }

    public function testAutowiringFailsForMissingDependency(): void
    {
        $this->expectException(ContainerException::class);
        $this->expectExceptionMessage('could not be resolved');

        $this->container->get(ServiceWithMissingDependency::class);
    }

    public function testAutowiringThrowsExceptionForUnresolvableParameter(): void
    {
        // Teste l'échec de résolution d'une primitive sans défaut
        $this->expectException(ContainerException::class);
        $this->expectExceptionMessage('Cannot resolve primitive parameter "impossible"');

        $this->container->get(ServiceWithUnresolvableParam::class);
    }

    public function testAutowiringThrowsExceptionForUninstantiableClass(): void
    {
        $this->expectException(ContainerException::class);
        $this->expectExceptionMessage('is not instantiable');

        // Use an abstract class instead of an interface.
        // class_exists returns true for abstract classes, so Container::build calls autowire(),
        // which then fails at $reflector->isInstantiable().
        $this->container->get(AbstractHelperClass::class);
    }

    public function testCircularDependencyDetection(): void
    {
        $this->expectException(ContainerException::class);
        $this->expectExceptionMessage('Circular dependency detected');

        // Create a cycle: Service A depends on B, B depends on A
        $this->container->set('A', static fn(ContainerInterface $c) => $c->get('B'));
        $this->container->set('B', static fn(ContainerInterface $c) => $c->get('A'));

        // Trigger the cycle
        $this->container->get('A');
    }

    public function testSetObjectMemoizesTheInstanceForReset(): void
    {
        // RFC-021 §4.1 regression: a caller-built object registered via set()
        // must participate in the per-request reset() loop EVEN IF no get()
        // ever resolves it (it may be injected directly at boot, like the
        // auth SecurityContext).
        $service = new ResettableSpyService();
        $this->container->set('spy', $service);

        $this->container->reset();

        static::assertTrue($service->wasReset, 'set(object) must memoize the instance into the reset() loop.');
        static::assertSame($service, $this->container->get('spy'), 'get() must return the memoized instance.');
    }

    public function testSetClosureStaysALazyFactory(): void
    {
        $built = false;
        $this->container->set('lazy', static function () use (&$built): object {
            $built = true;

            return new \stdClass();
        });

        $this->container->reset();

        static::assertFalse($built, 'reset() must not force lazy factories to build.');
    }
}

class ResettableSpyService implements \Waffle\Commons\Contracts\Service\ResettableInterface
{
    public bool $wasReset = false;

    #[\Override]
    public function reset(): void
    {
        $this->wasReset = true;
    }
}

class ServiceWithNullableParamNoDefault
{
    public function __construct(
        public ?UnboundInterfaceForTest $dependency,
    ) {}
}

interface UnboundInterfaceForTest {}

class ServiceWithMissingDependency
{
    public function __construct(
        public \NonExistentClass $dependency,
    ) {}
}
