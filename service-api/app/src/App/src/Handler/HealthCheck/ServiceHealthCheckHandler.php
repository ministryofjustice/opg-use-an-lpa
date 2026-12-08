<?php

declare(strict_types=1);

namespace App\Handler\HealthCheck;

use App\DataAccess\Repository\ActorUsersInterface;
use App\Exception\NotFoundException;
use Fig\Http\Message\StatusCodeInterface;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * Service health check as defined by OPG ADR-007.
 *
 * Checks only those components within the Use a Lasting Power of Attorney service boundary. It must remain
 * fast as it is used for uptime monitoring (Route53 health checks fail responses slower than 2 seconds).
 */
final class ServiceHealthCheckHandler implements RequestHandlerInterface
{
    public function __construct(
        private readonly ActorUsersInterface $actorUsers,
        private readonly string $version,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $dynamo = $this->checkDynamo();

        return new JsonResponse(
            [
                'version' => $this->version,
                'dynamo'  => $dynamo,
                'healthy' => $dynamo['healthy'],
            ],
            $dynamo['healthy']
                ? StatusCodeInterface::STATUS_OK
                : StatusCodeInterface::STATUS_SERVICE_UNAVAILABLE,
        );
    }

    /**
     * @return array{healthy: bool, response_time: float, message?: string}
     */
    private function checkDynamo(): array
    {
        $start = microtime(true);

        try {
            $this->actorUsers->get('XXXXXXXXXXXX');

            $data = ['healthy' => true];
        } catch (NotFoundException) {
            $data = ['healthy' => true];
        } catch (Throwable $e) {
            $data = [
                'healthy' => false,
                'message' => $e->getMessage(),
            ];
        }

        $data['response_time'] = round(microtime(true) - $start, 3);

        return $data;
    }
}
