<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Container\Helper;

final readonly class ServiceWithDefaultsAroundDependency
{
    public function __construct(
        public ServiceWithoutDependencies $service,
        public int $count = 3,
        public string $label = 'default',
    ) {}
}
