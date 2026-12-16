<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\LpasCollectionHandler;
use App\Service\Lpa\LpaManagerInterface;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(LpasCollectionHandler::class)]
final class LpasCollectionHandlerTest extends TestCase
{
    public static function viewerCodeOptions(): array
    {
        return [
            'not requested'      => [
                [],
                false,
            ],
            'requested'          => [
                ['withViewerCodes' => '1'],
                true,
            ],
            'explicitly refused' => [
                ['withViewerCodes' => 'false'],
                false,
            ],
        ];
    }

    #[Test]
    #[DataProvider('viewerCodeOptions')]
    public function it_returns_the_users_lpas(array $query, bool $withViewerCodes): void
    {
        $lpas = ['actor-token' => ['user-lpa-actor-token' => 'actor-token']];

        $lpaManager = $this->createMock(LpaManagerInterface::class);
        $lpaManager
            ->expects($this->once())
            ->method('getAllActiveForUser')
            ->with('user-id', 'session-id', $withViewerCodes)
            ->willReturn($lpas);

        $request = (new ServerRequest())
            ->withAttribute('actor-id', 'user-id')
            ->withAttribute('actor-session', 'session-id')
            ->withQueryParams($query);

        $sut = new LpasCollectionHandler($lpaManager);

        $response = $sut->handle($request);

        $this->assertSame($lpas, json_decode((string) $response->getBody(), true));
    }
}
