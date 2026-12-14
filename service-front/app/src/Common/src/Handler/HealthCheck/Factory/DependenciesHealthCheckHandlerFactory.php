<?php

declare(strict_types=1);

namespace Common\Handler\HealthCheck\Factory;

use Common\Handler\HealthCheck\DependenciesHealthCheckHandler;
use Common\Service\HealthCheck\ApiHealthCheck;
use Psr\Container\ContainerInterface;

final class DependenciesHealthCheckHandlerFactory
{
    public function __invoke(ContainerInterface $container): DependenciesHealthCheckHandler
    {
        return new DependenciesHealthCheckHandler(
            $container->get(ApiHealthCheck::class),
            $container->get('config')['version'],
        );
    }
}
