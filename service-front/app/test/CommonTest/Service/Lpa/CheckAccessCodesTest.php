<?php

declare(strict_types=1);

namespace CommonTest\Service\Lpa;

use Common\Entity\CaseActor;
use Common\Entity\CombinedLpa;
use Common\Entity\Lpa;
use Common\Service\ApiClient\Client as ApiClient;
use Common\Service\Lpa\CheckAccessCodes;
use Common\Service\Lpa\ViewerCodeService;
use phpDocumentor\Reflection\Types\Void_;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ArrayObject;

use function PHPUnit\Framework\assertTrue;

#[CoversClass(CheckAccessCodes::class)]
class CheckAccessCodesTest extends TestCase
{
    private CaseActor $actor;
    private string $actorLpaToken;
    private ApiClient&MockObject $apiClientProphecy;
    private LoggerInterface&MockObject $loggerProphecy;
    private CheckAccessCodes $checkAccessCodes;
    private Lpa $lpa;
    private ArrayObject $shareCodes;
    public ViewerCodeService&MockObject $viewerCodeService;

    public function setUp(): void
    {
        $this->createStub(LoggerInterface::class);

        $this->apiClientProphecy = $this->createMock(ApiClient::class);
        $this->loggerProphecy    = $this->createMock(LoggerInterface::class);

        $this->actorLpaToken = '0123-01-01-01-012345';
        $this->actor         = new CaseActor();
        $this->actor->setId(2222);
        $this->actor->setUId('700000000997');
        $this->actor->setFirstname('Firstname');
        $this->actor->setSurname('Surname');

        $this->lpa = new Lpa();
        $this->lpa->setId(1111);
        $this->lpa->setUId('700000001111');
        $this->lpa->setDonor($this->actor);
        $this->lpa->setCaseSubtype('pfa');
    }

    #[Test]
    public function it_calls_getsharedcodes_only_once(): void
    {
        $this->shareCodes = new ArrayObject(
            [
                0 => [
                    'ActorId'      => 700000001111,
                    'CreatedBy'    => 'John' . ' ' . 'Will',
                    'Added'        => '2020-09-16 22:00:00',
                    'ViewerCode'   => 'ABCD',
                    'Organisation' => 'TestOrg1',
                ],
            ]
        );

        $this->viewerCodeService = $this->createMock(ViewerCodeService::class);
        $this->viewerCodeService
            ->expects($this->once())
            ->method('getShareCodes')
            ->with($this->actorLpaToken, false)
            ->willReturn($this->shareCodes);


        $this->checkAccessCodes = new CheckAccessCodes(
            $this->viewerCodeService,
            $this->loggerProphecy
        );

        $result = ($this->checkAccessCodes)($this->actorLpaToken, $this->lpa);

        //$this > self::assertEquals($result, new ArrayObject($this->lpaArrayData));
        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertEquals($result[0]['ActorId'], $this->shareCodes[0]['ActorId']);
    }

    #[Test]
    public function returns_empty_arrayobject_when_there_are_no_codes(): void
    {
        $this->shareCodes        = new ArrayObject(
            []
        );
        $this->viewerCodeService = $this->createMock(ViewerCodeService::class);
        $this->viewerCodeService
            ->method('getShareCodes')
            ->with($this->actorLpaToken, false)
            ->willReturn($this->shareCodes);

        $this->checkAccessCodes = new CheckAccessCodes(
            $this->viewerCodeService,
            $this->loggerProphecy
        );

        $result = ($this->checkAccessCodes)($this->actorLpaToken, $this->lpa);

        //$this > self::assertEquals($result, new ArrayObject($this->lpaArrayData));
        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertEquals(null, $result[0]);
    }
}
