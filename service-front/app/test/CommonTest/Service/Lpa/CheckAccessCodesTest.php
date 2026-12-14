<?php

namespace CommonTest\Service\Lpa;

use Common\Service\ApiClient\Client as ApiClient;
use Common\Service\Lpa\CheckAccessCodes;
use Common\Service\Lpa\RemoveLpa;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(CheckAccessCodes::class)]
class CheckAccessCodesTest extends TestCase
{
    public function setUp(): void
    {
        $this->actorLpaToken = '0123-01-01-01-012345';

        $this->apiClientProphecy = $this->createMock(ApiClient::class);
        $this->loggerProphecy = $this->createMock(LoggerInterface::class);

        $this->checkAccessCodes = new CheckAccessCodes();
    }
}