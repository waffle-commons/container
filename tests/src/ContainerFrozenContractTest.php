<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Container;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Waffle\Commons\Container\Container;
use Waffle\Commons\Contracts\Container\CompilableContainerInterface;
use Waffle\Commons\Contracts\Container\Exception\ContainerExceptionInterface;
use Waffle\Commons\Contracts\Container\Exception\NotFoundExceptionInterface;
use Waffle\Commons\Contracts\Container\LockableContainerInterface;
use WaffleTests\Commons\Container\Helper\ServiceWithoutDependencies;

/**
 * The 0.1.0-beta8 container contract (BC ledger D-074 to D-077): get() returns an object, registration closes
 * at lock(), and the AOT compiler reads the class definitions.
 */
final class ContainerFrozenContractTest extends TestCase
{
    public function testDeclaresTheLockableAndCompilableSeamsDirectly(): void
    {
        $interfaces = new \ReflectionClass(Container::class)->getInterfaceNames();

        static::assertContains(LockableContainerInterface::class, $interfaces);
        static::assertContains(CompilableContainerInterface::class, $interfaces);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function nonObjectResults(): iterable
    {
        yield 'a string' => ['a plain string'];
        yield 'null' => [null];
    }

    #[DataProvider('nonObjectResults')]
    public function testGetRefusesAFactoryResultThatIsNotAnObject(?string $result): void
    {
        $container = new Container();
        $container->set('entry', static fn(): ?string => $result);

        try {
            $container->get('entry');
            static::fail('get() returned a non-object entry.');
        } catch (ContainerExceptionInterface $exception) {
            static::assertNotInstanceOf(NotFoundExceptionInterface::class, $exception);
            static::assertStringContainsString('"entry"', $exception->getMessage());
        }
    }

    public function testGetRefusesANonObjectEntryEveryTime(): void
    {
        $container = new Container();
        $builds = 0;
        $container->set('entry', static function () use (&$builds): string {
            $builds++;

            return 'a plain string';
        });

        $refusals = 0;
        foreach ([1, 2] as $_) {
            try {
                $container->get('entry');
                static::fail('get() returned a non-object entry.');
            } catch (ContainerExceptionInterface) {
                $refusals++;
            }
        }

        static::assertSame(2, $refusals);
        static::assertSame(1, $builds);
    }

    /** @deprecated since 0.1.0-beta8: tests a deprecated method; removed with it in 1.0.0-RC1 */
    public function testMemoiseStillHandsBackANonObjectResult(): void
    {
        $container = new Container();
        $container->set('entry', static fn(): string => 'unused');

        static::assertSame('compiled', $container->memoise('entry', static fn(): string => 'compiled'));
    }

    /** @deprecated since 0.1.0-beta8: tests a deprecated method; removed with it in 1.0.0-RC1 */
    public function testClassDefinitionsListOnlyTheClassNameDefinitions(): void
    {
        $instance = new stdClass();
        $container = new Container([
            'by-class' => ServiceWithoutDependencies::class,
            'by-factory' => static fn(): stdClass => new stdClass(),
        ]);
        $container->set('by-instance', $instance);
        $container->set('also-by-class', stdClass::class);

        static::assertSame(
            ['by-class' => ServiceWithoutDependencies::class, 'also-by-class' => stdClass::class],
            $container->classDefinitions(),
        );
    }

    /** @deprecated since 0.1.0-beta8: tests a deprecated method; removed with it in 1.0.0-RC1 */
    public function testClassDefinitionsHaveNoSideEffectAndStayReadableAfterLock(): void
    {
        $container = new Container(['by-class' => ServiceWithoutDependencies::class]);
        $container->lock();

        static::assertSame(['by-class' => ServiceWithoutDependencies::class], $container->classDefinitions());
        static::assertSame(['by-class' => ServiceWithoutDependencies::class], $container->classDefinitions());
    }

    public function testLockIsIdempotentAndRegistrationStaysClosed(): void
    {
        $container = new Container();
        $container->lock();
        $container->lock();

        $this->expectException(ContainerExceptionInterface::class);
        $container->set('late', stdClass::class);
    }

    public function testResetNeverUnlocks(): void
    {
        $container = new Container();
        $container->lock();
        $container->reset();

        $this->expectException(ContainerExceptionInterface::class);
        $container->set('late', stdClass::class);
    }
}
