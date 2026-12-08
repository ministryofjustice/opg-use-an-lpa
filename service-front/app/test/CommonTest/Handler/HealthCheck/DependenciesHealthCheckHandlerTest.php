<?php

declare(strict_types=1);

namespace CommonTest\Handler\HealthCheck;

use Common\Handler\HealthCheck\DependenciesHealthCheckHandler;
use Common\Service\HealthCheck\ApiHealthCheckInterface;
use Fig\Http\Message\StatusCodeInterface;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DependenciesHealthCheckHandler::class)]
class DependenciesHealthCheckHandlerTest extends TestCase
{
    public static function apiHealthProvider(): array
    {
        return [
            'healthy'   => [
                true,
                StatusCodeInterface::STATUS_OK,
            ],
            'unhealthy' => [
                false,
                StatusCodeInterface::STATUS_SERVICE_UNAVAILABLE,
            ],
        ];
    }

    #[Test]
    #[DataProvider('apiHealthProvider')]
    public function it_reports_the_health_of_the_api_check(bool $healthy, int $expectedStatus): void
    {
        $apiResult = [
            'healthy'       => $healthy,
            'response_time' => 0.1,
        ];

        $apiHealthCheck = $this->createMock(ApiHealthCheckInterface::class);
        $apiHealthCheck
            ->expects($this->once())
            ->method('check')
            ->with('/health-check/dependencies')
            ->willReturn($apiResult);

        $handler = new DependenciesHealthCheckHandler($apiHealthCheck, 'dev');

        $response = $handler->handle(new ServerRequest());
        $json     = json_decode((string) $response->getBody(), true);

        $this->assertSame($expectedStatus, $response->getStatusCode());
        $this->assertSame($healthy, $json['healthy']);
        $this->assertSame('dev', $json['version']);
        $this->assertSame($apiResult, $json['dependencies']);
    }
}
