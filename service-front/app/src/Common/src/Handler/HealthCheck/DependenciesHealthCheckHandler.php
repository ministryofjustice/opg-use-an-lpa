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
 * Dependency health check as defined by OPG ADR-007.
 *
 * Reports the status of the external services the API depends upon. Not suitable for uptime monitoring.
 */
final class DependenciesHealthCheckHandler implements RequestHandlerInterface
{
    public function __construct(
        private readonly ApiHealthCheckInterface $apiHealthCheck,
        private readonly string $version,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $dependencies = $this->apiHealthCheck->check('/health-check/dependencies');

        return new JsonResponse(
            [
                'healthy'      => $dependencies['healthy'],
                'version'      => $this->version,
                'dependencies' => $dependencies,
            ],
            $dependencies['healthy']
                ? StatusCodeInterface::STATUS_OK
                : StatusCodeInterface::STATUS_SERVICE_UNAVAILABLE,
            [],
            JSON_PRETTY_PRINT,
        );
    }
}
