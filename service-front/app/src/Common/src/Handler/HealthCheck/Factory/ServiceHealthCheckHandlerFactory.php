<?php

declare(strict_types=1);

namespace Common\Handler\HealthCheck\Factory;

use Common\Handler\HealthCheck\ServiceHealthCheckHandler;
use Common\Service\HealthCheck\ApiHealthCheck;
use Psr\Container\ContainerInterface;

final class ServiceHealthCheckHandlerFactory
{
    public function __invoke(ContainerInterface $container): ServiceHealthCheckHandler
    {
        return new ServiceHealthCheckHandler(
            $container->get(ApiHealthCheck::class),
            $container->get('config')['version'],
        );
    }
}
