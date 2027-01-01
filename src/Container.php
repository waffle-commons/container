<?php

declare(strict_types=1);

namespace Waffle\Commons\Container;

use Closure;
use IgorPhp\IgorBundle\Attribute\WorkerSafe;
use Throwable;
use Waffle\Commons\Container\Compliance\ComplianceScanner;
use Waffle\Commons\Container\Exception\ContainerException;
use Waffle\Commons\Container\Exception\NotFoundException;
use Waffle\Commons\Contracts\Container\CompilableContainerInterface;
use Waffle\Commons\Contracts\Container\Exception\ContainerExceptionInterface;
use Waffle\Commons\Contracts\Container\Exception\NotFoundExceptionInterface;
use Waffle\Commons\Contracts\Container\LockableContainerInterface;
use Waffle\Commons\Contracts\Service\ResettableInterface;

final class Container implements LockableContainerInterface, CompilableContainerInterface
{
    /** @var array<string, null|object|string> Cached instances of services */
    #[WorkerSafe(reason: 'worker-lifetime memoization of DI singletons; frozen by lock() before any request')]
    private array $instances = [];

    /** @var array<string, object|string> Definitions of services: a class name, a Closure factory or an instance */
    #[WorkerSafe(reason: 'boot-time service registration; frozen by lock() before any request')]
    private array $definitions = [];

    /** @var array<string, true> Stack of services currently being resolved (for circular dependency detection) */
    #[WorkerSafe(reason: 'transient circular-dependency guard; added and removed within the same resolve() call')]
    private array $resolving = [];

    /** Prevents overriding core services after the container is locked */
    #[WorkerSafe(reason: 'one-shot boot latch flipped once after wiring; never mutated per request')]
    private bool $locked = false;

    /** @var array<string, true> Core service identifiers that must never be overridden */
    private const array CORE_SERVICES = [
        \Psr\Container\ContainerInterface::class => true,
    ];

    /**
     * @param array<string, object|string> $definitions Pre-loaded service definitions: a class name, a Closure
     *        factory or an instance, by id.
     * @param bool $strictComplianceScan DIAG-02: when true, {@see self::lock()} runs the boot-time
     *        state-reset compliance scan (dev mode only). Defaults to false ⇒ zero cost in production.
     */
    public function __construct(
        array $definitions = [],
        private readonly bool $strictComplianceScan = false,
    ) {
        $this->definitions = $definitions;
    }

    /**
     * Finds an entry of the container by its identifier and returns it.
     *
     * An entry is always an object: a factory or a definition that yields anything else (a string, null) is
     * refused, every time it is asked for. memoise() still hands such a result back to a compiled container.
     *
     * @param string $id Identifier of the entry to look for.
     * @throws NotFoundExceptionInterface  No entry was found for this identifier.
     * @throws ContainerExceptionInterface The entry could not be built (a circular dependency included), or it
     *                                     is not an object.
     */
    #[\Override]
    public function get(string $id): object
    {
        // Return the memoised instance first — a cache hit is the hot path and
        // must short-circuit before any resolution work.
        //
        // Beta-1 fix: the previous implementation stored this decision in a
        // `$this->checks` instance flag that was set on the first cache hit and
        // never cleared. Because the Container is a resident-worker singleton,
        // that flag stayed `true` for the life of the worker and made every later
        // *uncached* get() return `$this->instances[$id]` (i.e. null) instead of
        // building the service — a cross-request contamination bug.
        $instance = array_key_exists($id, $this->instances)
            ? $this->instances[$id]
            : $this->hold($id, fn(): object|string|null => $this->build($id));

        if (!is_object($instance)) {
            throw new ContainerException(sprintf(
                'Entry "%s" resolved to %s, not an object: a factory must return an object.',
                $id,
                get_debug_type($instance),
            ));
        }

        return $instance;
    }

    /**
     * Returns the instance this container holds for `$id`, building it with `$build`
     * and memoising it the first time.
     *
     * A compiled container (AOT, RFC-019) builds through it the ids it wires without
     * reflection: whichever path resolves an id first, every later resolution returns
     * that instance, and this container's `reset()` is the only cascade over it.
     *
     * @deprecated since 0.1.0-beta8: only the compiled container calls it, which is retired (RFC-019); removed in
     *             1.0.0-RC1. An application calls get()
     *
     * @param Closure(): (object|string|null) $build Builds the instance; called at most once per id.
     * @throws NotFoundException  When the container cannot resolve `$id` (`has()` is false).
     * @throws ContainerException When `$id` is already being resolved further up the stack.
     */
    public function memoise(string $id, Closure $build): object|string|null
    {
        return array_key_exists($id, $this->instances) ? $this->instances[$id] : $this->hold($id, $build);
    }

    /**
     * Builds the instance of an id the container does not hold yet, and keeps it.
     *
     * It keeps an instance, never a definition, so it stays open after `lock()`, but
     * only for an id the container can resolve: it never adds one.
     *
     * @param Closure(): (object|string|null) $build Builds the instance; called at most once per id.
     * @throws NotFoundException  When the container cannot resolve `$id` (`has()` is false).
     * @throws ContainerException When `$id` is already being resolved further up the stack.
     */
    private function hold(string $id, Closure $build): object|string|null
    {
        // Beta-1 hardening (audit: "Eliminate Exceptions for Control Flow"):
        // fail fast on unknown identifiers so callers can use `has()` as a
        // cheap precondition instead of catching NotFoundException downstream.
        // Checked here, so no caller can add an id after lock().
        if (!$this->has($id)) {
            throw new NotFoundException("Service or class \"{$id}\" not found.");
        }

        // Circular-dependency guard: `$id` is already mid-resolution up the stack.
        if (array_key_exists($id, $this->resolving)) {
            throw new ContainerException("Circular dependency detected while resolving service \"{$id}\".");
        }

        $this->resolving[$id] = true;
        try {
            $instance = $build();
            $this->instances[$id] = $instance;
        } finally {
            unset($this->resolving[$id]);
        }

        return $instance;
    }

    /**
     * Returns true if the container can return an entry for the given identifier.
     * Returns false otherwise.
     */
    #[\Override]
    public function has(string $id): bool
    {
        return array_key_exists($id, $this->definitions) || class_exists($id);
    }

    /**
     * Registers a service or a factory in the container.
     *
     * @param string $id The service identifier (usually FQCN).
     * @param object|class-string $concrete A class name to autowire, a Closure factory (it receives this
     *        container) or an instance.
     * @throws ContainerException If the container is locked or if attempting to override a core service.
     */
    #[\Override]
    public function set(string $id, object|string $concrete): void
    {
        if ($this->locked) {
            throw new ContainerException(sprintf('Cannot register service "%s": container is locked after boot.', $id));
        }

        if ((self::CORE_SERVICES[$id] ?? null) !== null && ($this->definitions[$id] ?? null) !== null) {
            throw new ContainerException(sprintf('Cannot override core service "%s".', $id));
        }

        $this->definitions[$id] = $concrete;

        // An already-built object IS the singleton instance: memoize it now so
        // (a) get() returns it without a build() pass, and (b) services
        // implementing ResettableInterface participate in the per-request
        // reset() loop even when no get() ever resolves them (they may be
        // injected directly at boot, e.g. the RFC-021 SecurityContext).
        // Closures stay lazy factories and are excluded.
        if (is_object($concrete) && !$concrete instanceof Closure) {
            $this->instances[$id] = $concrete;
        }
    }

    /**
     * Locks the container to prevent further service registration.
     * Call this after the boot sequence is complete. A second call leaves it locked; reset() never unlocks it.
     *
     * @throws ContainerException When the dev-mode compliance scan (DIAG-02) finds a leaking shared service.
     */
    #[\Override]
    public function lock(): void
    {
        if ($this->locked) {
            return;
        }

        // DIAG-02 (dev only): fail the boot if a shared service would leak mutable
        // state across worker requests. Runs once, here, after all wiring.
        if ($this->strictComplianceScan) {
            new ComplianceScanner()->scan($this->instances);
        }

        $this->locked = true;
    }

    /**
     * The registered ids whose definition is a class name, mapped to that class name: what the AOT compiler
     * (container:compile) wires. Closure factories and instances are left out. Reading has no side effect.
     *
     * @deprecated since 0.1.0-beta8: read by the AOT compiler only, and the compiled container is retired (RFC-019);
     *             removed in 1.0.0-RC1
     *
     * @return array<string, string>
     */
    #[\Override]
    public function classDefinitions(): array
    {
        $classes = [];
        foreach ($this->definitions as $id => $definition) {
            if (!is_string($definition)) {
                continue;
            }

            $classes[$id] = $definition;
        }

        return $classes;
    }

    /**
     * Builds an instance of the service.
     *
     * @throws ContainerException
     * @throws NotFoundException
     */
    private function build(string $id): object|string|null
    {
        $concrete = $this->definitions[$id] ?? $id;

        // Handle closures/factories
        if ($concrete instanceof Closure) {
            return $concrete($this);
        }

        // Handle objects (already instantiated)
        if (is_object($concrete)) {
            return $concrete;
        }

        // Handle class strings (Autowiring)
        if (class_exists($concrete)) {
            return new Autowire(container: $this)->load(class: $concrete);
        }

        throw new NotFoundException("Service or class \"{$id}\" not found.");
    }

    /**
     * Clean all stateful services
     * This method is called by the Kernel at the end of each worker loop
     *
     * Each service is reset in isolation: a throwing `reset()` never skips the services after it (they would keep
     * their request state on a resident worker). The first failure is rethrown once every service has been reset.
     *
     * @throws Throwable The first exception a service's `reset()` threw.
     */
    #[\Override]
    public function reset(): void
    {
        $failure = null;

        foreach ($this->instances as $_ => $service) {
            if (!$service instanceof ResettableInterface) {
                continue;
            }

            try {
                $service->reset();
            } catch (Throwable $exception) {
                $failure ??= $exception;
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
    }
}
