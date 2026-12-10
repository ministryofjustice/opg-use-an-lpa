<?php

declare(strict_types=1);

namespace CommonTest\Handler\HealthCheck\Factory;

use Common\Handler\HealthCheck\Factory\ServiceHealthCheckHandlerFactory;
use Common\Handler\HealthCheck\ServiceHealthCheckHandler;
use Common\Service\HealthCheck\ApiHealthCheck;
use Common\Service\HealthCheck\ApiHealthCheckInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(ServiceHealthCheckHandlerFactory::class)]
class ServiceHealthCheckHandlerFactoryTest extends TestCase
{
    #[Test]
    public function it_creates_a_service_health_check_handler(): void
    {
        $container = $this->createStub(ContainerInterface::class);
        $container
            ->method('get')
            ->willReturnMap(
                [
                    [
                        'config',
                        ['version' => 'dev'],
                    ],
                    [
                        ApiHealthCheck::class,
                        $this->createStub(ApiHealthCheckInterface::class),
                    ],
                ]
            );

        $handler = (new ServiceHealthCheckHandlerFactory())($container);

        $this->assertInstanceOf(ServiceHealthCheckHandler::class, $handler);
    }
}
