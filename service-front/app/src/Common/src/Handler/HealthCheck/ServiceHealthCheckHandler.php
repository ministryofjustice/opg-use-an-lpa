<?php

declare(strict_types=1);

namespace Common\Handler\HealthCheck;

use Common\Service\HealthCheck\ApiHealthCheckInterface;
use Fig\Http\Message\StatusCodeInterface;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Service health check as defined by OPG ADR-007.
 *
 * Proves the service is working end to end within its boundary by checking the API's service health check.
 * Used for uptime monitoring so it must remain fast.
 */
final class ServiceHealthCheckHandler implements RequestHandlerInterface
{
    public function __construct(
        private readonly ApiHealthCheckInterface $apiHealthCheck,
        private readonly string $version,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $api = $this->apiHealthCheck->check('/health-check/service');

        return new JsonResponse(
            [
                'healthy' => $api['healthy'],
                'version' => $this->version,
                'api'     => $api,
            ],
            $api['healthy']
                ? StatusCodeInterface::STATUS_OK
                : StatusCodeInterface::STATUS_SERVICE_UNAVAILABLE,
            [],
            JSON_PRETTY_PRINT,
        );
    }
}
