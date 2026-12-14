<?php

declare(strict_types=1);

namespace AppTest\Handler\HealthCheck;

use App\DataAccess\Repository\ActorUsersInterface;
use App\Exception\NotFoundException;
use App\Handler\HealthCheck\ServiceHealthCheckHandler;
use Fig\Http\Message\StatusCodeInterface;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(ServiceHealthCheckHandler::class)]
class ServiceHealthCheckHandlerTest extends TestCase
{
    #[Test]
    public function it_reports_ok_when_dynamo_is_reachable(): void
    {
        $actorUsers = $this->createMock(ActorUsersInterface::class);
        $actorUsers
            ->expects($this->once())
            ->method('get')
            ->with('XXXXXXXXXXXX')
            ->willThrowException(new NotFoundException('User not found'));

        $handler = new ServiceHealthCheckHandler($actorUsers, $this->createStub(LoggerInterface::class), 'dev');

        $response = $handler->handle(new ServerRequest());
        $json     = json_decode((string) $response->getBody(), true);

        $this->assertSame(StatusCodeInterface::STATUS_OK, $response->getStatusCode());
        $this->assertSame('dev', $json['version']);
        $this->assertTrue($json['ok']);
        $this->assertTrue($json['dynamo']['ok']);
        $this->assertArrayHasKey('response_time', $json['dynamo']['details']);
    }

    #[Test]
    public function it_reports_ok_when_the_lookup_returns_a_record(): void
    {
        $actorUsers = $this->createStub(ActorUsersInterface::class);
        $actorUsers
            ->method('get')
            ->willReturn([]);

        $handler = new ServiceHealthCheckHandler($actorUsers, $this->createStub(LoggerInterface::class), 'dev');

        $response = $handler->handle(new ServerRequest());

        $this->assertSame(StatusCodeInterface::STATUS_OK, $response->getStatusCode());
    }

    #[Test]
    public function it_reports_not_ok_when_dynamo_is_unreachable(): void
    {
        $actorUsers = $this->createStub(ActorUsersInterface::class);
        $actorUsers
            ->method('get')
            ->willThrowException(new RuntimeException('Dynamo unavailable'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects($this->once())
            ->method('error')
            ->with(
                $this->stringContains('dynamo'),
                $this->callback(fn (array $context): bool => $context['message'] === 'Dynamo unavailable'),
            );

        $handler = new ServiceHealthCheckHandler($actorUsers, $logger, 'dev');

        $response = $handler->handle(new ServerRequest());
        $json     = json_decode((string) $response->getBody(), true);

        $this->assertSame(StatusCodeInterface::STATUS_SERVICE_UNAVAILABLE, $response->getStatusCode());
        $this->assertFalse($json['ok']);
        $this->assertFalse($json['dynamo']['ok']);
        $this->assertArrayNotHasKey('message', $json['dynamo']['details']);
    }
}
