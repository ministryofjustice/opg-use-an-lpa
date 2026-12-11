<?php

declare(strict_types=1);

namespace App\Handler\HealthCheck;

use App\DataAccess\ApiGateway\RequestSignerFactory;
use App\DataAccess\ApiGateway\SignatureType;
use App\Exception\RequestSigningException;
use App\Service\Email\EmailClient;
use Closure;
use Fig\Http\Message\StatusCodeInterface;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Dependency health check as defined by OPG ADR-007.
 *
 * Reports the status of services outside the Use a Lasting Power of Attorney service boundary.
 *
 * @psalm-type DependencyResult = array{ok: bool, details: array{response_code?: int, response_time?: float}}
 */
final class DependenciesHealthCheckHandler implements RequestHandlerInterface
{
    /**
     * @param Closure(): EmailClient $emailClientFactory Resolved when checked so that missing Notify configuration is
     *                                                 reported as a failed dependency rather than an error
     */
    public function __construct(
        private readonly ClientInterface $httpClient,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly RequestSignerFactory $requestSignerFactory,
        private readonly Closure $emailClientFactory,
        private readonly LoggerInterface $logger,
        private readonly string $version,
        private readonly string $siriusApiUrl,
        private readonly string $lpaStoreApiUrl,
        private readonly string $codesApiUrl,
        private readonly string $iapImagesApiUrl,
        private readonly string $oneLoginDiscoveryUrl,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $dependencies = [
            'sirius_api'     => $this->check('sirius_api', $this->checkSiriusEndpoint(...)),
            'lpa_store_api'  => $this->check('lpa_store_api', $this->checkLpaStoreEndpoint(...)),
            'lpa_codes_api'  => $this->check('lpa_codes_api', $this->checkCodesApiEndpoint(...)),
            'iap_images_api' => $this->check('iap_images_api', $this->checkIapImagesApi(...)),
            'one_login'      => $this->check('one_login', $this->checkOneLogin(...)),
            'notify'         => $this->check('notify', $this->checkNotify(...)),
        ];

        $ok = array_reduce(
            $dependencies,
            fn (bool $carry, array $dependency): bool => $carry && $dependency['ok'],
            true,
        );

        return new JsonResponse(
            [
                'ok'      => $ok,
                'version' => $this->version,
                ...$dependencies,
            ],
            $ok
                ? StatusCodeInterface::STATUS_OK
                : StatusCodeInterface::STATUS_SERVICE_UNAVAILABLE,
        );
    }

    /**
     * @return DependencyResult
     * @throws RequestSigningException|ClientExceptionInterface
     */
    private function checkIapImagesApi(): array
    {
        $request = $this->requestFactory->createRequest(
            'GET',
            sprintf('%s/v1/healthcheck', $this->iapImagesApiUrl),
        );

        return $this->httpCheck(($this->requestSignerFactory)()->sign($request));
    }

    /**
     * @return DependencyResult
     * @throws RequestSigningException|ClientExceptionInterface
     */
    private function checkSiriusEndpoint(): array
    {
        $request = $this->requestFactory->createRequest(
            'GET',
            sprintf('%s/v1/healthcheck', $this->siriusApiUrl),
        );

        return $this->httpCheck(($this->requestSignerFactory)()->sign($request));
    }

    /**
     * @return DependencyResult
     * @throws RequestSigningException|ClientExceptionInterface
     */
    private function checkCodesApiEndpoint(): array
    {
        $request = $this->requestFactory->createRequest(
            'GET',
            sprintf('%s/v1/healthcheck', $this->codesApiUrl),
        );

        return $this->httpCheck(($this->requestSignerFactory)()->sign($request));
    }

    /**
     * @return DependencyResult
     * @throws RequestSigningException|ClientExceptionInterface
     */
    private function checkLpaStoreEndpoint(): array
    {
        $request = $this->requestFactory->createRequest(
            'GET',
            sprintf('%s/health-check', $this->lpaStoreApiUrl),
        );
        $signer  = ($this->requestSignerFactory)(SignatureType::DataStoreLpas, 'use-an-lpa-api-healthcheck');

        return $this->httpCheck($signer->sign($request));
    }

    /**
     * Fetches the OpenID discovery document that the authentication flow relies upon.
     *
     * @return DependencyResult
     * @throws ClientExceptionInterface
     */
    private function checkOneLogin(): array
    {
        return $this->httpCheck($this->requestFactory->createRequest('GET', $this->oneLoginDiscoveryUrl));
    }

    /**
     * @return DependencyResult
     */
    private function checkNotify(): array
    {
        ($this->emailClientFactory)()->healthCheck();

        return [
            'ok'      => true,
            'details' => [],
        ];
    }

    /**
     * @return DependencyResult
     * @throws ClientExceptionInterface
     */
    private function httpCheck(RequestInterface $request): array
    {
        $response = $this->httpClient->sendRequest($request);

        return [
            'ok'      => $response->getStatusCode() === StatusCodeInterface::STATUS_OK,
            'details' => ['response_code' => $response->getStatusCode()],
        ];
    }

    /**
     * Runs a dependency check, timing it and treating any exception as the dependency being unavailable. The
     * failure reason is logged rather than returned as this endpoint is publicly accessible.
     *
     * @param callable(): DependencyResult $dependencyCheck
     * @return DependencyResult
     */
    private function check(string $dependency, callable $dependencyCheck): array
    {
        $start = microtime(true);

        try {
            $result = $dependencyCheck();
        } catch (Throwable $e) {
            $this->logger->error(
                'Dependency health check for {dependency} failed: {message}',
                [
                    'dependency' => $dependency,
                    'message'    => $e->getMessage(),
                    'exception'  => $e,
                ],
            );

            $result = [
                'ok'      => false,
                'details' => [],
            ];
        }

        $result['details']['response_time'] = round(microtime(true) - $start, 3);

        return $result;
    }
}
