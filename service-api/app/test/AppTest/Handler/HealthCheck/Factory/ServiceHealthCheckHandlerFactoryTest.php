<?php

declare(strict_types=1);

namespace AppTest\Handler\HealthCheck\Factory;

use App\DataAccess\Repository\ActorUsersInterface;
use App\Handler\HealthCheck\Factory\ServiceHealthCheckHandlerFactory;
use App\Handler\HealthCheck\ServiceHealthCheckHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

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
                        ActorUsersInterface::class,
                        $this->createStub(ActorUsersInterface::class),
                    ],
                    [
                        LoggerInterface::class,
                        $this->createStub(LoggerInterface::class),
                    ],
                ]
            );

        $handler = (new ServiceHealthCheckHandlerFactory())($container);

        $this->assertInstanceOf(ServiceHealthCheckHandler::class, $handler);
    }
}
