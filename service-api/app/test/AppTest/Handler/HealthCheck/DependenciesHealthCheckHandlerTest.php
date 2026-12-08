<?php

declare(strict_types=1);

namespace AppTest\Handler\HealthCheck;

use App\DataAccess\ApiGateway\RequestSigner;
use App\DataAccess\ApiGateway\RequestSignerFactory;
use App\Handler\HealthCheck\DependenciesHealthCheckHandler;
use Fig\Http\Message\StatusCodeInterface;
use Laminas\Diactoros\Request;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

#[CoversClass(DependenciesHealthCheckHandler::class)]
class DependenciesHealthCheckHandlerTest extends TestCase
{
    private ClientInterface&MockObject $httpClient;
    private DependenciesHealthCheckHandler $handler;

    protected function setUp(): void
    {
        $this->httpClient = $this->createMock(ClientInterface::class);

        $requestFactory = $this->createMock(RequestFactoryInterface::class);
        $requestFactory
            ->method('createRequest')
            ->willReturnCallback(fn (string $method, string $uri): RequestInterface => new Request($uri, $method));

        $requestSigner = $this->createMock(RequestSigner::class);
        $requestSigner
            ->method('sign')
            ->willReturnArgument(0);

        $requestSignerFactory = $this->createMock(RequestSignerFactory::class);
        $requestSignerFactory
            ->method('__invoke')
            ->willReturn($requestSigner);

        $this->handler = new DependenciesHealthCheckHandler(
            $this->httpClient,
            $requestFactory,
            $requestSignerFactory,
            'dev',
            'http://sirius',
            'http://lpa-store',
            'http://codes',
            'http://iap-images',
        );
    }

    #[Test]
    public function it_reports_healthy_when_all_dependencies_are_healthy(): void
    {
        $requestedUris = [];

        $this->httpClient
            ->expects($this->exactly(4))
            ->method('sendRequest')
            ->willReturnCallback(
                function (RequestInterface $request) use (&$requestedUris): Response {
                    $requestedUris[] = (string) $request->getUri();

                    return new Response(status: StatusCodeInterface::STATUS_OK);
                }
            );

        $response = $this->handler->handle(new ServerRequest());
        $json     = json_decode((string) $response->getBody(), true);

        $this->assertSame(StatusCodeInterface::STATUS_OK, $response->getStatusCode());
        $this->assertSame(
            [
                'http://sirius/v1/healthcheck',
                'http://lpa-store/health-check',
                'http://codes/v1/healthcheck',
                'http://iap-images/v1/healthcheck',
            ],
            $requestedUris,
        );
        $this->assertSame('dev', $json['version']);
        $this->assertTrue($json['healthy']);
        $this->assertArrayNotHasKey('dynamo', $json);

        foreach (['sirius_api', 'lpa_store_api', 'lpa_codes_api', 'iap_images_api'] as $dependency) {
            $this->assertTrue($json[$dependency]['healthy']);
            $this->assertArrayHasKey('response_time', $json[$dependency]);
        }
    }

    #[Test]
    public function it_reports_unhealthy_when_a_dependency_is_unhealthy_or_unreachable(): void
    {
        $this->httpClient
            ->method('sendRequest')
            ->willReturnCallback(
                fn (RequestInterface $request): Response => match ($request->getUri()->getHost()) {
                    'sirius' => new Response(status: StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR),
                    'codes'  => throw new RuntimeException('Connection refused'),
                    default  => new Response(status: StatusCodeInterface::STATUS_OK),
                }
            );

        $response = $this->handler->handle(new ServerRequest());
        $json     = json_decode((string) $response->getBody(), true);

        $this->assertSame(StatusCodeInterface::STATUS_SERVICE_UNAVAILABLE, $response->getStatusCode());
        $this->assertFalse($json['healthy']);
        $this->assertFalse($json['sirius_api']['healthy']);
        $this->assertFalse($json['lpa_codes_api']['healthy']);
        $this->assertTrue($json['lpa_store_api']['healthy']);
        $this->assertTrue($json['iap_images_api']['healthy']);
    }
}
