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
            'ok'     => [
                true,
                StatusCodeInterface::STATUS_OK,
            ],
            'not ok' => [
                false,
                StatusCodeInterface::STATUS_SERVICE_UNAVAILABLE,
            ],
        ];
    }

    #[Test]
    #[DataProvider('apiHealthProvider')]
    public function it_reports_the_status_of_the_api_dependencies_check(bool $ok, int $expectedStatus): void
    {
        $apiResult = [
            'ok'            => $ok,
            'response_time' => 0.1,
        ];

        $apiHealthCheck = $this->createMock(ApiHealthCheckInterface::class);
        $apiHealthCheck
            ->expects($this->once())
            ->method('check')
            ->with('/health-check/dependencies', 'ok')
            ->willReturn($apiResult);

        $handler = new DependenciesHealthCheckHandler($apiHealthCheck, 'dev');

        $response = $handler->handle(new ServerRequest());
        $json     = json_decode((string) $response->getBody(), true);

        $this->assertSame($expectedStatus, $response->getStatusCode());
        $this->assertSame($ok, $json['ok']);
        $this->assertSame('dev', $json['version']);
        $this->assertSame($apiResult, $json['dependencies']);
    }
}
