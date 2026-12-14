<?php

declare(strict_types=1);

namespace CommonTest\Handler\HealthCheck\Factory;

use Common\Handler\HealthCheck\Factory\DependenciesHealthCheckHandlerFactory;
use Common\Handler\HealthCheck\DependenciesHealthCheckHandler;
use Common\Service\HealthCheck\ApiHealthCheck;
use Common\Service\HealthCheck\ApiHealthCheckInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(DependenciesHealthCheckHandlerFactory::class)]
class DependenciesHealthCheckHandlerFactoryTest extends TestCase
{
    #[Test]
    public function it_creates_a_dependencies_health_check_handler(): void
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

        $handler = (new DependenciesHealthCheckHandlerFactory())($container);

        $this->assertInstanceOf(DependenciesHealthCheckHandler::class, $handler);
    }
}
