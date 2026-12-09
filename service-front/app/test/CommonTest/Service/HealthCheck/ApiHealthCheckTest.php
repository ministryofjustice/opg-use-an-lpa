<?php

declare(strict_types=1);

namespace CommonTest\Service\HealthCheck;

use Common\Exception\ApiException;
use Common\Service\ApiClient\Client as ApiClient;
use Common\Service\HealthCheck\ApiHealthCheck;
use Fig\Http\Message\StatusCodeInterface;
use Laminas\Diactoros\Response\JsonResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ApiHealthCheck::class)]
class ApiHealthCheckTest extends TestCase
{
    #[Test]
    public function it_returns_the_api_response_when_healthy(): void
    {
        $apiClient = $this->createMock(ApiClient::class);
        $apiClient
            ->expects($this->once())
            ->method('httpGet')
            ->with('/health-check/service')
            ->willReturn(['healthy' => true, 'dynamo' => ['healthy' => true]]);

        $result = (new ApiHealthCheck($apiClient))->check('/health-check/service');

        $this->assertTrue($result['healthy']);
        $this->assertSame(['healthy' => true], $result['dynamo']);
        $this->assertArrayHasKey('response_time', $result);
    }

    #[Test]
    public function it_is_unhealthy_when_the_api_response_does_not_declare_health(): void
    {
        $apiClient = $this->createStub(ApiClient::class);
        $apiClient
            ->method('httpGet')
            ->willReturn([]);

        $result = (new ApiHealthCheck($apiClient))->check('/health-check/service');

        $this->assertFalse($result['healthy']);
    }

    #[Test]
    public function it_returns_the_api_details_when_the_api_reports_unhealthy(): void
    {
        $response = new JsonResponse(
            [
                'ok'         => false,
                'sirius_api' => ['ok' => false],
            ],
            StatusCodeInterface::STATUS_SERVICE_UNAVAILABLE,
        );

        $apiClient = $this->createStub(ApiClient::class);
        $apiClient
            ->method('httpGet')
            ->willThrowException(ApiException::create(null, $response));

        $result = (new ApiHealthCheck($apiClient))->check('/health-check/dependencies', 'ok');

        $this->assertFalse($result['ok']);
        $this->assertSame(['ok' => false], $result['sirius_api']);
        $this->assertArrayHasKey('response_time', $result);
    }

    #[Test]
    public function it_is_unhealthy_when_the_api_cannot_be_reached(): void
    {
        $apiClient = $this->createStub(ApiClient::class);
        $apiClient
            ->method('httpGet')
            ->willThrowException(ApiException::create('Error whilst making http GET request', null, null, 502));

        $result = (new ApiHealthCheck($apiClient))->check('/health-check/service');

        $this->assertFalse($result['healthy']);
        $this->assertArrayHasKey('response_time', $result);
    }

    #[Test]
    public function it_is_unhealthy_when_an_unexpected_error_occurs(): void
    {
        $apiClient = $this->createStub(ApiClient::class);
        $apiClient
            ->method('httpGet')
            ->willThrowException(new RuntimeException('Unexpected'));

        $result = (new ApiHealthCheck($apiClient))->check('/health-check/service');

        $this->assertFalse($result['healthy']);
    }

    #[Test]
    public function it_normalises_the_given_status_key(): void
    {
        $apiClient = $this->createStub(ApiClient::class);
        $apiClient
            ->method('httpGet')
            ->willReturn(['ok' => true]);

        $result = (new ApiHealthCheck($apiClient))->check('/health-check/dependencies', 'ok');

        $this->assertTrue($result['ok']);
        $this->assertArrayNotHasKey('healthy', $result);
    }
}
