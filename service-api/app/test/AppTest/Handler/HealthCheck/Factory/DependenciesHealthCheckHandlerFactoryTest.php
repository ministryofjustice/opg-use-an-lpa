<?php

declare(strict_types=1);

namespace AppTest\Handler\HealthCheck\Factory;

use App\DataAccess\ApiGateway\RequestSignerFactory;
use App\Handler\HealthCheck\DependenciesHealthCheckHandler;
use App\Handler\HealthCheck\Factory\DependenciesHealthCheckHandlerFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Log\LoggerInterface;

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
                        [
                            'version'            => 'dev',
                            'sirius_api'         => ['endpoint' => 'localhost'],
                            'codes_api'          => ['endpoint' => 'localhost'],
                            'iap_images_api'     => ['endpoint' => 'localhost'],
                            'lpa_data_store_api' => ['endpoint' => 'localhost'],
                            'one_login'          => ['discovery_url' => 'localhost'],
                        ],
                    ],
                    [
                        ClientInterface::class,
                        $this->createStub(ClientInterface::class),
                    ],
                    [
                        RequestFactoryInterface::class,
                        $this->createStub(RequestFactoryInterface::class),
                    ],
                    [
                        RequestSignerFactory::class,
                        $this->createStub(RequestSignerFactory::class),
                    ],
                    [
                        LoggerInterface::class,
                        $this->createStub(LoggerInterface::class),
                    ],
                ]
            );

        $handler = (new DependenciesHealthCheckHandlerFactory())($container);

        $this->assertInstanceOf(DependenciesHealthCheckHandler::class, $handler);
    }
}
