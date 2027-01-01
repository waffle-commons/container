<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Container;

use ReflectionClassConstant;
use ReflectionNamedType;
use Waffle\Commons\Container\Container;

/**
 * Class constants are typed (AGENTS.md §1).
 */
final class ContainerConstantTypeTest extends AbstractTestCase
{
    public function testCoreServicesConstantIsTypedArray(): void
    {
        $type = new ReflectionClassConstant(Container::class, 'CORE_SERVICES')->getType();

        static::assertInstanceOf(ReflectionNamedType::class, $type);
        static::assertSame('array', $type->getName());
    }
}
