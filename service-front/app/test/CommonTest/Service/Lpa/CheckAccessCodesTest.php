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
use DateTime;

use function PHPUnit\Framework\assertTrue;

#[CoversClass(CheckAccessCodes::class)]
class CheckAccessCodesTest extends TestCase
{
    private CaseActor $donor;

    /** @var CaseActor[] */
    private array $attorneys;

    /** @var CaseActor[] */
    private array $trustCorporations;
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

        $this->donor = new CaseActor();
        $this->donor->setId(2222);
        $this->donor->setUId('700000000997');
        $this->donor->setFirstname('Firstname');
        $this->donor->setSurname('Surname');

        $this->attorneys[0] = new CaseActor();
        $this->attorneys[0] ->setId(2567);
        $this->attorneys[0]->setUId('93458976');
        $this->attorneys[0]->setFirstname('Barbara');
        $this->attorneys[0]->setSurname('Test');

        $this->trustCorporations[0] = new CaseActor();
        $this->trustCorporations[0] ->setId(4567);
        $this->trustCorporations[0]->setUId('700000000119');
        $this->trustCorporations[0]->setFirstname('Test1');
        $this->trustCorporations[0]->setSurname('Corp');

        $this->lpa = new Lpa();
        $this->lpa->setId(1111);
        $this->lpa->setUId('700000001111');
        $this->lpa->setDonor($this->donor);
        $this->lpa->setAttorneys($this->attorneys);
        $this->lpa->setTrustCorporations($this->trustCorporations);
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
                    'Expires'      => (new DateTime('+1 week'))->format('c'),
                    'UserLpaActor' => '0123-01-01-01-012345',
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

    #[Test]
    public function it_should_return_the_code_unchanged_when_there_is_no_actor_id(): void
    {
        $this->shareCodes        = new ArrayObject(
            [
                0 => [
                    'CreatedBy'    => 'John' . ' ' . 'Will',
                    'Added'        => '2020-09-16 22:00:00',
                    'ViewerCode'   => 'ABCD',
                    'Organisation' => 'TestOrg1',
                    'Expires'      => (new DateTime('+1 week'))->format('c'),
                    'UserLpaActor' => '0123-01-01-01-012345',
                ],
            ]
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

        $this->assertEquals($result[0], $this->shareCodes[0]);
    }

    #[Test]
    public function it_should_resolve_the_donor_by_id(): void
    {
        $this->shareCodes        = new ArrayObject(
            [
                0 => [
                    'ActorId'      => 700000000997,
                    'CreatedBy'    => 'John' . ' ' . 'Will',
                    'Added'        => '2020-09-16 22:00:00',
                    'ViewerCode'   => 'ABCD',
                    'Organisation' => 'TestOrg1',
                    'Expires'      => (new DateTime('+1 week'))->format('c'),
                    'UserLpaActor' => '0123-01-01-01-012345',
                ],
            ]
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

        $donor    = $this->lpa->getDonor();
        $actorUID = $donor->getUID();
        $result   = ($this->checkAccessCodes)($this->actorLpaToken, $this->lpa);
        $this->assertEquals($result[0]['ActorId'], $actorUID);
        $this->assertEquals($result[0]['CreatedBy'], $this->shareCodes[0]['CreatedBy']);
    }

    #[Test]
    public function it_should_resolve_an_attorney_by_uid(): void
    {
        $this->shareCodes        = new ArrayObject(
            [
                0 => [
                    'ActorId'      => 93458976,
                    'CreatedBy'    => 'Firstname' . ' ' . 'Surname',
                    'Added'        => '2020-09-16 22:00:00',
                    'ViewerCode'   => 'ABCD',
                    'Organisation' => 'TestOrg1',
                    'Expires'      => (new DateTime('+1 week'))->format('c'),
                    'UserLpaActor' => '0123-01-01-01-012345',
                ],
            ]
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

        $attorney = $this->lpa->getAttorneys();
        $this->assertIsArray($attorney);
        $attorneyUID = $attorney[0]->getUID();
        $result      = ($this->checkAccessCodes)($this->actorLpaToken, $this->lpa);
        $this->assertEquals($result[0]['ActorId'], $attorneyUID);
        $this->assertEquals($result[0]['CreatedBy'], $this->shareCodes[0]['CreatedBy']);
    }

    #[Test]
    public function it_should_resolve_a_trust_corporation(): void
    {
        $this->shareCodes        = new ArrayObject(
            [
                0 => [
                    'ActorId'      => 700000000119,
                    'CreatedBy'    => 'Test1' . ' ' . 'Corp',
                    'Added'        => '2020-09-16 22:00:00',
                    'ViewerCode'   => 'ABCD',
                    'Organisation' => 'TestOrg1',
                    'Expires'      => (new DateTime('+1 week'))->format('c'),
                    'UserLpaActor' => '0123-01-01-01-012345',
                ],
            ]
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

        $trustCorporation            = $this->lpa->getTrustCorporations();
        $trustCorporationUID         = $trustCorporation[0]->getUID();
        $trustCorporationCompanyName = $trustCorporation[0]->getCompanyName();
        $result                      = ($this->checkAccessCodes)($this->actorLpaToken, $this->lpa);
        $this->assertEquals($result[0]['ActorId'], $trustCorporationUID);
        $this->assertEquals($result[0]['CreatedBy'], $trustCorporationCompanyName);
    }

    #[Test]
    public function it_should_not_set_created_by_when_nothing_matches(): void
    {
        $this->shareCodes        = new ArrayObject(
            [
                0 => [
                    'ActorId'      => 234567,
                    'CreatedBy'    => 'Test1' . ' ' . 'Corp',
                    'Added'        => '2020-09-16 22:00:00',
                    'ViewerCode'   => 'ABCD',
                    'Organisation' => 'TestOrg1',
                    'Expires'      => (new DateTime('+1 week'))->format('c'),
                    'UserLpaActor' => '0123-01-01-01-012345',
                ],
            ]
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
        $this->assertArrayNotHasKey('CreatedBy', $result);
    }

    #[Test]
    public function returns_cancellable_code_as_true_when_the_sharecode_expires_in_the_future_for_the_same_ActorToken(): void
    {
        $this->shareCodes        = new ArrayObject(
            [
                0 => [
                    'ActorId'      => 700000001111,
                    'CreatedBy'    => 'John' . ' ' . 'Will',
                    'Added'        => '2020-09-16 22:00:00',
                    'ViewerCode'   => 'ABCD',
                    'Organisation' => 'TestOrg1',
                    'Expires'      => (new DateTime('+1 week'))->format('c'),
                    'UserLpaActor' => '0123-01-01-01-012345',
                    'Cancellable'  => true,
                ],
            ]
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

        $this->assertArrayHasKey('Cancellable', $result[0]);
        $this->assertEquals($result[0]['Cancellable'], true);
    }

    #[Test]
    public function returns_cancellable_code_as_false_when_the_sharecode_expired_yesterday(): void
    {
        $this->shareCodes        = new ArrayObject(
            [
                0 => [
                    'ActorId'      => 700000001111,
                    'CreatedBy'    => 'John' . ' ' . 'Will',
                    'Added'        => '2020-09-16 22:00:00',
                    'ViewerCode'   => 'ABCD',
                    'Organisation' => 'TestOrg1',
                    'Expires'      => (new DateTime('-1 day'))->format('c'),
                    'UserLpaActor' => '0123-01-01-01-012345',
                    'Cancellable'  => false,
                ],
            ]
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

        $this->assertArrayHasKey('Cancellable', $result[0]);
        $this->assertEquals($result[0]['Cancellable'], false);
    }

    #[Test]
    public function returns_cancellable_code_as_false_when_the_sharecode_has_already_a_cancelled_key(): void
    {
        $this->shareCodes        = new ArrayObject(
            [
                0 => [
                    'ActorId'      => 700000001111,
                    'CreatedBy'    => 'John' . ' ' . 'Will',
                    'Added'        => '2020-09-16 22:00:00',
                    'ViewerCode'   => 'ABCD',
                    'Organisation' => 'TestOrg1',
                    'Expires'      => (new DateTime('-1 day'))->format('c'),
                    'UserLpaActor' => '0123-01-01-01-012345',
                    'Cancelled'    => true,
                    'Cancellable'  => false,
                ],
            ]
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

        $this->assertArrayHasKey('Cancellable', $result[0]);
        $this->assertEquals($result[0]['Cancellable'], false);
    }

    #[Test]
    public function returns_cancellable_code_as_false_when_the_sharecode_UserLpaActor_is_a_different_token(): void
    {
        $this->shareCodes        = new ArrayObject(
            [
                0 => [
                    'ActorId'      => 700000001111,
                    'CreatedBy'    => 'John' . ' ' . 'Will',
                    'Added'        => '2020-09-16 22:00:00',
                    'ViewerCode'   => 'ABCD',
                    'Organisation' => 'TestOrg1',
                    'Expires'      => (new DateTime('+1 week'))->format('c'),
                    'UserLpaActor' => '0123-01-01-01-012345',
                    'Cancellable'  => false,
                ],
            ]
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

        $this->assertArrayHasKey('Cancellable', $result[0]);
        $this->assertEquals($result[0]['Cancellable'], false);
    }

    #[Test]
    public function returns_cancellable_code_as_true_when_the_sharecode_expires_end_of_today(): void
    {
        $endOfToday              = (new DateTime('now'))->setTime(23, 59, 59)->format('c');
        $this->shareCodes        = new ArrayObject(
            [
                0 => [
                    'ActorId'      => 700000001111,
                    'CreatedBy'    => 'John' . ' ' . 'Will',
                    'Added'        => '2020-09-16 22:00:00',
                    'ViewerCode'   => 'ABCD',
                    'Organisation' => 'TestOrg1',
                    'Expires'      => $endOfToday,
                    'UserLpaActor' => '0123-01-01-01-012345',
                    'Cancellable'  => true,
                ],
            ]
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

        $this->assertArrayHasKey('Cancellable', $result[0]);
        $this->assertEquals($result[0]['Cancellable'], true);
    }
}
