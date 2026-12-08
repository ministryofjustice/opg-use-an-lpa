<?php

declare(strict_types=1);

namespace Common\Service\HealthCheck;

use Common\Exception\ApiException;
use Common\Service\ApiClient\Client as ApiClient;
use Throwable;

/**
 * Fetches a health check result from the API, normalising failures so that callers can always report the
 * API's details alongside a "healthy" flag and the time the check took.
 */
final class ApiHealthCheck implements ApiHealthCheckInterface
{
    public function __construct(private readonly ApiClient $apiClient)
    {
    }

    public function check(string $path): array
    {
        $start = microtime(true);

        try {
            $data            = $this->apiClient->httpGet($path);
            $data['healthy'] = ($data['healthy'] ?? false) === true;
        } catch (ApiException $e) {
            $data            = $this->decodeErrorResponse($e);
            $data['healthy'] = false;
        } catch (Throwable) {
            $data = ['healthy' => false];
        }

        $data['response_time'] = round(microtime(true) - $start, 3);

        return $data;
    }

    /**
     * An unhealthy API responds with a non 200 status code, which the API client raises as an exception. The
     * response body still contains the details of what is unhealthy, so recover it where possible.
     */
    private function decodeErrorResponse(ApiException $exception): array
    {
        try {
            $body = $exception->getResponse()->getBody();
            $body->rewind();

            $data = json_decode($body->getContents(), true);
        } catch (Throwable) {
            $data = null;
        }

        return is_array($data) ? $data : [];
    }
}
