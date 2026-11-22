<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Container;

use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use Waffle\Commons\Container\Autowire;
use Waffle\Commons\Container\Compliance\ComplianceScanner;
use Waffle\Commons\Container\Container;
use Waffle\Commons\Container\Exception\ComplianceException;
use Waffle\Commons\Container\Exception\ContainerException;
use Waffle\Commons\Container\Exception\NotFoundException;

/**
 * Every method that implements an interface method or overrides a parent method carries `#[\Override]`
 * (AGENTS.md §1): the attribute is what turns a renamed interface method into a compile-time error instead of
 * a dead method.
 */
final class OverrideAttributeTest extends AbstractTestCase
{
    /** @return iterable<string, array{class-string}> */
    public static function containerClasses(): iterable
    {
        foreach ([
            Autowire::class,
            ComplianceScanner::class,
            Container::class,
            ComplianceException::class,
            ContainerException::class,
            NotFoundException::class,
        ] as $class) {
            yield $class => [$class];
        }
    }

    /** @param class-string $class */
    #[DataProvider('containerClasses')]
    public function testEveryImplementingOrOverridingMethodCarriesOverride(string $class): void
    {
        $reflection = new ReflectionClass($class);
        $missing = [];

        foreach ($reflection->getMethods() as $method) {
            if (
                $method->getDeclaringClass()->getName() !== $class
                || !$this->implementsOrOverrides($reflection, $method)
            ) {
                continue;
            }

            if ($method->getAttributes(\Override::class) !== []) {
                continue;
            }

            $missing[] = $method->getName();
        }

        static::assertSame([], $missing);
    }

    /** @param ReflectionClass<object> $reflection */
    private function implementsOrOverrides(ReflectionClass $reflection, ReflectionMethod $method): bool
    {
        if ($method->isConstructor() || $method->isPrivate()) {
            return false;
        }

        $name = $method->getName();
        foreach ($reflection->getInterfaces() as $interface) {
            if ($interface->hasMethod($name)) {
                return true;
            }
        }

        $parent = $reflection->getParentClass();

        return $parent !== false && $parent->hasMethod($name) && !$parent->getMethod($name)->isPrivate();
    }
}
