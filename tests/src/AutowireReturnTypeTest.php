<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Container;

use ReflectionMethod;
use ReflectionNamedType;
use Waffle\Commons\Container\Autowire;

/**
 * Autowiring only ever instantiates a class, so its return type states `object`, not a wider union.
 */
final class AutowireReturnTypeTest extends AbstractTestCase
{
    public function testLoadAndAutowireReturnAnObject(): void
    {
        foreach (['load', 'autowire'] as $method) {
            $type = new ReflectionMethod(Autowire::class, $method)->getReturnType();

            static::assertInstanceOf(ReflectionNamedType::class, $type, $method);
            static::assertSame('object', $type->getName(), $method);
            static::assertFalse($type->allowsNull(), $method);
        }
    }
}
