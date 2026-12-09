<?php

declare(strict_types=1);

namespace Common\Service\HealthCheck;

interface ApiHealthCheckInterface
{
    /**
     * Fetches the health check found at the given API path.
     *
     * @param string $statusKey The key the API uses to report its overall status, which is normalised to a bool
     * @return array<string, mixed> The API response, with the status key and a response_time added
     */
    public function check(string $path, string $statusKey = 'healthy'): array;
}
