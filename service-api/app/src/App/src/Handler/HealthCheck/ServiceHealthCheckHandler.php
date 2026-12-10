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
use Psr\Log\LoggerInterface;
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
        private readonly LoggerInterface $logger,
        private readonly string $version,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $dynamo = $this->checkDynamo();

        return new JsonResponse(
            [
                'ok'      => $dynamo['ok'],
                'version' => $this->version,
                'dynamo'  => $dynamo,
            ],
            $dynamo['ok']
                ? StatusCodeInterface::STATUS_OK
                : StatusCodeInterface::STATUS_SERVICE_UNAVAILABLE,
        );
    }

    /**
     * The failure reason is logged rather than returned as this endpoint is publicly accessible.
     *
     * @return array{ok: bool, details: array{response_time: float}}
     */
    private function checkDynamo(): array
    {
        $start = microtime(true);
        $ok    = true;

        try {
            $this->actorUsers->get('XXXXXXXXXXXX');
        } catch (NotFoundException) {
            // The user does not exist, but DynamoDB answered
        } catch (Throwable $e) {
            $this->logger->error(
                'Service health check for dynamo failed: {message}',
                [
                    'message'   => $e->getMessage(),
                    'exception' => $e,
                ],
            );

            $ok = false;
        }

        return [
            'ok'      => $ok,
            'details' => ['response_time' => round(microtime(true) - $start, 3)],
        ];
    }
}
