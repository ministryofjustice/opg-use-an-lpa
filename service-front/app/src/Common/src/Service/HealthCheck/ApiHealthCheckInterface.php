<?php

declare(strict_types=1);

namespace Common\Service\HealthCheck;

interface ApiHealthCheckInterface
{
    /**
     * Fetches the health check found at the given API path.
     *
     * @return array<string, mixed>&array{ok: bool, response_time: float} The API response, with its "ok"
     *                                                                     status normalised to a bool
     */
    public function check(string $path): array;
}
