<?php

declare(strict_types=1);

namespace AppTest\Handler\HealthCheck;

use Alphagov\Notifications\Exception\ApiException as NotifyApiException;
use App\DataAccess\ApiGateway\RequestSigner;
use App\DataAccess\ApiGateway\RequestSignerFactory;
use App\Handler\HealthCheck\DependenciesHealthCheckHandler;
use App\Service\Email\EmailClient;
use Closure;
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
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(DependenciesHealthCheckHandler::class)]
class DependenciesHealthCheckHandlerTest extends TestCase
{
    private const array DEPENDENCIES = [
        'sirius_api',
        'lpa_store_api',
        'lpa_codes_api',
        'iap_images_api',
        'one_login',
        'notify',
    ];

    private ClientInterface&MockObject $httpClient;
    private EmailClient&MockObject $emailClient;
    private LoggerInterface&MockObject $logger;
    private RequestFactoryInterface&MockObject $requestFactory;
    private RequestSignerFactory&MockObject $requestSignerFactory;
    private DependenciesHealthCheckHandler $handler;

    protected function setUp(): void
    {
        $this->httpClient  = $this->createMock(ClientInterface::class);
        $this->emailClient = $this->createMock(EmailClient::class);
        $this->logger      = $this->createMock(LoggerInterface::class);

        $this->requestFactory = $this->createMock(RequestFactoryInterface::class);
        $this->requestFactory
            ->method('createRequest')
            ->willReturnCallback(fn (string $method, string $uri): RequestInterface => new Request($uri, $method));

        $requestSigner = $this->createMock(RequestSigner::class);
        $requestSigner
            ->method('sign')
            ->willReturnArgument(0);

        $this->requestSignerFactory = $this->createMock(RequestSignerFactory::class);
        $this->requestSignerFactory
            ->method('__invoke')
            ->willReturn($requestSigner);

        $this->handler = $this->createHandler(fn (): EmailClient => $this->emailClient);
    }

    private function createHandler(Closure $emailClientFactory): DependenciesHealthCheckHandler
    {
        return new DependenciesHealthCheckHandler(
            $this->httpClient,
            $this->requestFactory,
            $this->requestSignerFactory,
            $emailClientFactory,
            $this->logger,
            'dev',
            'http://sirius',
            'http://lpa-store',
            'http://codes',
            'http://iap-images',
            'http://one-login/.well-known/openid-configuration',
        );
    }

    #[Test]
    public function it_reports_ok_when_all_dependencies_are_ok(): void
    {
        $requestedUris = [];

        $this->httpClient
            ->expects($this->exactly(5))
            ->method('sendRequest')
            ->willReturnCallback(
                function (RequestInterface $request) use (&$requestedUris): Response {
                    $requestedUris[] = (string) $request->getUri();

                    return new Response(status: StatusCodeInterface::STATUS_OK);
                }
            );

        $this->emailClient
            ->expects($this->once())
            ->method('healthCheck');

        $this->logger
            ->expects($this->never())
            ->method('error');

        $response = $this->handler->handle(new ServerRequest());
        $json     = json_decode((string) $response->getBody(), true);

        $this->assertSame(StatusCodeInterface::STATUS_OK, $response->getStatusCode());
        $this->assertSame(
            [
                'http://sirius/v1/healthcheck',
                'http://lpa-store/health-check',
                'http://codes/v1/healthcheck',
                'http://iap-images/v1/healthcheck',
                'http://one-login/.well-known/openid-configuration',
            ],
            $requestedUris,
        );
        $this->assertTrue($json['ok']);
        $this->assertSame('dev', $json['version']);
        $this->assertArrayNotHasKey('dynamo', $json);

        foreach (self::DEPENDENCIES as $dependency) {
            $this->assertTrue($json[$dependency]['ok'], $dependency);
            $this->assertArrayHasKey('response_time', $json[$dependency]['details']);
        }

        $this->assertSame(StatusCodeInterface::STATUS_OK, $json['sirius_api']['details']['response_code']);
        $this->assertArrayNotHasKey('response_code', $json['notify']['details']);
    }

    #[Test]
    public function it_reports_not_ok_when_a_dependency_is_unhealthy_or_unreachable(): void
    {
        $this->httpClient
            ->method('sendRequest')
            ->willReturnCallback(
                fn (RequestInterface $request): Response => match ($request->getUri()->getHost()) {
                    'sirius'    => new Response(status: StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR),
                    'codes'     => throw new RuntimeException('Connection refused'),
                    'one-login' => new Response(status: StatusCodeInterface::STATUS_SERVICE_UNAVAILABLE),
                    default     => new Response(status: StatusCodeInterface::STATUS_OK),
                }
            );

        $this->emailClient
            ->method('healthCheck')
            ->willThrowException(new NotifyApiException('Invalid token', 403, ['errors' => []], new Response()));

        $this->logger
            ->expects($this->exactly(2))
            ->method('error')
            ->with(
                $this->stringContains('Dependency health check'),
                $this->callback(
                    fn (array $context): bool => in_array($context['dependency'], ['lpa_codes_api', 'notify'], true)
                ),
            );

        $response = $this->handler->handle(new ServerRequest());
        $json     = json_decode((string) $response->getBody(), true);

        $this->assertSame(StatusCodeInterface::STATUS_SERVICE_UNAVAILABLE, $response->getStatusCode());
        $this->assertFalse($json['ok']);
        $this->assertFalse($json['sirius_api']['ok']);
        $this->assertSame(
            StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR,
            $json['sirius_api']['details']['response_code'],
        );
        $this->assertFalse($json['lpa_codes_api']['ok']);
        $this->assertArrayNotHasKey('response_code', $json['lpa_codes_api']['details']);
        $this->assertFalse($json['one_login']['ok']);
        $this->assertFalse($json['notify']['ok']);
        $this->assertTrue($json['lpa_store_api']['ok']);
        $this->assertTrue($json['iap_images_api']['ok']);
    }

    #[Test]
    public function it_reports_notify_as_not_ok_when_it_is_not_configured(): void
    {
        $this->httpClient
            ->method('sendRequest')
            ->willReturn(new Response(status: StatusCodeInterface::STATUS_OK));

        $this->logger
            ->expects($this->once())
            ->method('error')
            ->with(
                $this->anything(),
                $this->callback(fn (array $context): bool => $context['dependency'] === 'notify'),
            );

        $handler = $this->createHandler(fn (): EmailClient => throw new RuntimeException('Missing notify API key'));

        $response = $handler->handle(new ServerRequest());
        $json     = json_decode((string) $response->getBody(), true);

        $this->assertSame(StatusCodeInterface::STATUS_SERVICE_UNAVAILABLE, $response->getStatusCode());
        $this->assertFalse($json['ok']);
        $this->assertFalse($json['notify']['ok']);
        $this->assertTrue($json['one_login']['ok']);
    }
}
