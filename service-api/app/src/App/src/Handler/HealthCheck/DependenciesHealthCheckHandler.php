<?php

declare(strict_types=1);

namespace App\Handler\HealthCheck;

use App\DataAccess\ApiGateway\RequestSignerFactory;
use App\DataAccess\ApiGateway\SignatureType;
use App\Exception\RequestSigningException;
use Fig\Http\Message\StatusCodeInterface;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * Dependency health check as defined by OPG ADR-007.
 *
 * Reports the status of services outside the Use a Lasting Power of Attorney service boundary.
 */
final class DependenciesHealthCheckHandler implements RequestHandlerInterface
{
    public function __construct(
        private readonly ClientInterface $httpClient,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly RequestSignerFactory $requestSignerFactory,
        private readonly string $version,
        private readonly string $siriusApiUrl,
        private readonly string $lpaStoreApiUrl,
        private readonly string $codesApiUrl,
        private readonly string $iapImagesApiUrl,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $dependencies = [
            'sirius_api'     => $this->stopwatch($this->checkSiriusEndpoint(...)),
            'lpa_store_api'  => $this->stopwatch($this->checkLpaStoreEndpoint(...)),
            'lpa_codes_api'  => $this->stopwatch($this->checkCodesApiEndpoint(...)),
            'iap_images_api' => $this->stopwatch($this->checkIapImagesApi(...)),
        ];

        $healthy = array_reduce(
            $dependencies,
            fn (bool $carry, array $dependency): bool => $carry && $dependency['healthy'],
            true,
        );

        return new JsonResponse(
            [
                'version' => $this->version, ...$dependencies,
                'healthy' => $healthy,
            ],
            $healthy
                ? StatusCodeInterface::STATUS_OK
                : StatusCodeInterface::STATUS_SERVICE_UNAVAILABLE,
        );
    }

    /**
     * @throws RequestSigningException
     */
    private function checkIapImagesApi(): array
    {
        $request = $this->requestFactory->createRequest(
            'GET',
            sprintf('%s/v1/healthcheck', $this->iapImagesApiUrl),
        );
        $request = ($this->requestSignerFactory)()->sign($request);

        return $this->apiCall($request);
    }

    /**
     * @throws RequestSigningException
     */
    private function checkSiriusEndpoint(): array
    {
        $request = $this->requestFactory->createRequest(
            'GET',
            sprintf('%s/v1/healthcheck', $this->siriusApiUrl),
        );
        $request = ($this->requestSignerFactory)()->sign($request);

        return $this->apiCall($request);
    }

    /**
     * @throws RequestSigningException
     */
    private function checkCodesApiEndpoint(): array
    {
        $request = $this->requestFactory->createRequest(
            'GET',
            sprintf('%s/v1/healthcheck', $this->codesApiUrl),
        );
        $request = ($this->requestSignerFactory)()->sign($request);

        return $this->apiCall($request);
    }

    /**
     * @throws RequestSigningException
     */
    private function checkLpaStoreEndpoint(): array
    {
        $request = $this->requestFactory->createRequest(
            'GET',
            sprintf('%s/health-check', $this->lpaStoreApiUrl),
        );
        $request = ($this->requestSignerFactory)(
            SignatureType::DataStoreLpas,
            'use-an-lpa-api-healthcheck'
        )->sign($request);

        return $this->apiCall($request);
    }

    /**
     * @return array{healthy: bool}
     */
    private function apiCall(RequestInterface $signedRequest): array
    {
        try {
            $response = $this->httpClient->sendRequest($signedRequest);

            return ['healthy' => $response->getStatusCode() === StatusCodeInterface::STATUS_OK];
        } catch (Throwable) {
            return ['healthy' => false];
        }
    }

    /**
     * @param callable(): array{healthy: bool} $functionToTime
     * @return array{healthy: bool, response_time: float}
     */
    private function stopwatch(callable $functionToTime): array
    {
        $start = microtime(true);

        $data = $functionToTime();

        $data['response_time'] = round(microtime(true) - $start, 3);

        return $data;
    }
}
