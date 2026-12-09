<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Container;

use RuntimeException;
use Waffle\Commons\Container\Container;
use Waffle\Commons\Contracts\Service\ResettableInterface;

/**
 * One throwing `reset()` must not stop the cascade: every later resettable service still clears its request
 * state, and the first failure is rethrown once the loop has finished.
 */
final class ContainerResetIsolationTest extends AbstractTestCase
{
    public function testAThrowingResetDoesNotSkipTheServicesAfterIt(): void
    {
        $first = new RuntimeException('first reset failed');
        $second = new RuntimeException('second reset failed');
        $after = $this->recordingService();

        $container = new Container();
        $container->set('svc.throwing.first', $this->throwingService($first));
        $container->set('svc.throwing.second', $this->throwingService($second));
        $container->set('svc.after', $after);

        $caught = null;
        try {
            $container->reset();
        } catch (RuntimeException $exception) {
            $caught = $exception;
        }

        static::assertSame($first, $caught, 'reset() must rethrow the first failure.');
        static::assertSame(1, $after->resets, 'A service after a throwing reset() must still be reset.');
    }

    public function testResetWithoutFailureThrowsNothing(): void
    {
        $service = $this->recordingService();
        $container = new Container();
        $container->set('svc', $service);

        $container->reset();
        $container->reset();

        static::assertSame(2, $service->resets);
    }

    private function throwingService(RuntimeException $exception): ResettableInterface
    {
        return new readonly class($exception) implements ResettableInterface {
            public function __construct(
                private RuntimeException $exception,
            ) {}

            #[\Override]
            public function reset(): void
            {
                throw $this->exception;
            }
        };
    }

    /** @return ResettableInterface&object{resets: int} */
    private function recordingService(): object
    {
        return new class implements ResettableInterface {
            public int $resets = 0;

            #[\Override]
            public function reset(): void
            {
                $this->resets++;
            }
        };
    }
}
