<?php

declare(strict_types=1);

namespace App\Handler\HealthCheck\Factory;

use App\DataAccess\Repository\ActorUsersInterface;
use App\Handler\HealthCheck\ServiceHealthCheckHandler;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;

final class ServiceHealthCheckHandlerFactory
{
    /**
     * @throws NotFoundExceptionInterface|ContainerExceptionInterface
     */
    public function __invoke(ContainerInterface $container): ServiceHealthCheckHandler
    {
        return new ServiceHealthCheckHandler(
            $container->get(ActorUsersInterface::class),
            $container->get(LoggerInterface::class),
            $container->get('config')['version'],
        );
    }
}
