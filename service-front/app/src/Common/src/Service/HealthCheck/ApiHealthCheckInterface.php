<?php

declare(strict_types=1);

namespace Common\Service\HealthCheck;

interface ApiHealthCheckInterface
{
    /**
     * Fetches the health check found at the given API path.
     *
     * @return array{healthy: bool, response_time: float, ...}
     */
    public function check(string $path): array;
}
