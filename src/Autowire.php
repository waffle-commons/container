<?php

declare(strict_types=1);

namespace Waffle\Commons\Container;

use ReflectionClass;
use ReflectionException;
use ReflectionIntersectionType;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionUnionType;
use Waffle\Commons\Container\Exception\ContainerException;
use Waffle\Commons\Contracts\Container\ContainerInterface;

final class Autowire
{
    public function __construct(
        private readonly ContainerInterface $container,
    ) {}

    /**
     * The only caller (`Container::resolve()`) reaches this behind a
     * `class_exists()` guard, and `autowire()` reflects on the value
     * immediately — so a class-string is the real contract, not merely a
     * string. Stating it here is what keeps the narrowing alive across the
     * call boundary.
     *
     * @param class-string $class
     * @throws ContainerException|ReflectionException
     */
    public function load(string $class): object
    {
        return $this->autowire(class: $class);
    }

    /**
     * Resolves a class using reflection (Autowiring).
     *
     * @param class-string $class
     * @throws ContainerException|ReflectionException
     */
    private function autowire(string $class): object
    {
        $reflector = new ReflectionClass($class);

        if (!$reflector->isInstantiable()) {
            throw new ContainerException("Class \"{$class}\" is not instantiable.");
        }

        $constructor = $reflector->getConstructor();

        // If no constructor, simple instantiation
        if (null === $constructor) {
            return $reflector->newInstance();
        }

        // Resolve dependencies
        $dependencies = $this->resolveDependencies($constructor->getParameters());

        return $reflector->newInstance(...$dependencies);
    }

    /**
     * Builds the constructor arguments, keyed by parameter name. A parameter the container cannot fill but that
     * has a default is left out, so PHP applies its default; only objects (or `null` for a nullable class type)
     * are ever passed.
     *
     * @param ReflectionParameter[] $parameters
     * @return array<string, null|object>
     * @throws ContainerException
     */
    private function resolveDependencies(array $parameters): array
    {
        $dependencies = [];

        foreach ($parameters as $parameter) {
            // Skip variadic parameters — the container cannot collect variadic service lists
            if ($parameter->isVariadic()) {
                continue;
            }

            $type = $parameter->getType();

            // Intersection types (A&B) are not supported for autowiring
            if ($type instanceof ReflectionIntersectionType) {
                throw new ContainerException(sprintf(
                    'Parameter "%s" uses an intersection type which cannot be autowired.',
                    $parameter->getName(),
                ));
            }

            // Union types (A|B): try each non-builtin type left-to-right, use first
            // registered candidate. Beta-1 hardening: pre-check via has() instead of
            // catching NotFoundException — exceptions for control flow are a
            // measurable bottleneck on the autowire hot path.
            if ($type instanceof ReflectionUnionType) {
                $candidate = $this->registeredCandidate($type);

                if (null !== $candidate) {
                    $dependencies[$parameter->getName()] = $this->resolveObject($candidate);
                    continue;
                }

                if ($parameter->isDefaultValueAvailable()) {
                    continue;
                }

                throw new ContainerException(sprintf(
                    'Parameter "%s" with union type could not be resolved: no candidate type is registered or instantiable.',
                    $parameter->getName(),
                ));
            }

            // Case 1: No type or primitive (builtin) type — PHP applies the default if there is one
            if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
                if ($parameter->isDefaultValueAvailable()) {
                    continue;
                }

                throw new ContainerException("Cannot resolve primitive parameter \"{$parameter->getName()}\".");
            }

            // Case 2: Named class/interface type — pre-check the container instead
            // of catching NotFoundException after the fact (Beta-1 hardening: no
            // exceptions for control flow in the autowire hot path).
            $name = $type->getName();

            if ($this->container->has($name)) {
                $dependencies[$parameter->getName()] = $this->resolveObject($name);
                continue;
            }

            if ($parameter->allowsNull()) {
                $dependencies[$parameter->getName()] = null;
                continue;
            }

            throw new ContainerException(sprintf(
                'Dependency "%s" for parameter "%s" could not be resolved: not registered in the container.',
                $name,
                $parameter->getName(),
            ));
        }

        return $dependencies;
    }

    /**
     * The first class or interface of a union the container can resolve, or null.
     */
    private function registeredCandidate(ReflectionUnionType $type): ?string
    {
        foreach ($type->getTypes() as $unionType) {
            if (!$unionType instanceof ReflectionNamedType || $unionType->isBuiltin()) {
                continue;
            }

            $candidate = $unionType->getName();
            if ($this->container->has($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Resolves a class-typed dependency; an entry that is not an object can never fill such a parameter.
     *
     * @throws ContainerException
     */
    private function resolveObject(string $id): object
    {
        $dependency = $this->container->get(id: $id);

        if (!is_object($dependency)) {
            throw new ContainerException(sprintf(
                'Dependency "%s" resolved to a %s, not an object.',
                $id,
                get_debug_type($dependency),
            ));
        }

        return $dependency;
    }
}
