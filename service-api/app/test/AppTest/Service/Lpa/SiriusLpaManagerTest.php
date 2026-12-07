<?php

declare(strict_types=1);

namespace AppTest\Service\Lpa;

use App\DataAccess\Cache\SessionLpaCacheInterface;
use App\DataAccess\Repository\InstructionsAndPreferencesImagesInterface;
use App\DataAccess\Repository\LpasInterface;
use App\DataAccess\Repository\Response\InstructionsAndPreferencesImages;
use App\DataAccess\Repository\Response\Lpa;
use App\DataAccess\Repository\UserLpaActorMapInterface;
use App\DataAccess\Repository\ViewerCodeActivityInterface;
use App\DataAccess\Repository\ViewerCodesInterface;
use App\Enum\InstructionsAndPreferencesImagesResult;
use App\Exception\ApiException;
use App\Exception\MissingCodeExpiryException;
use App\Exception\NotFoundException;
use App\Service\Features\FeatureEnabled;
use App\Service\Lpa\Combined\FilterActiveActors;
use App\Service\Lpa\Combined\RejectInvalidLpa;
use App\Service\Lpa\IsValidLpa;
use App\Service\Lpa\ResolveActor;
use App\Service\Lpa\ResolveActor\ActorType;
use App\Service\Lpa\ResolveActor\LpaActor;
use App\Service\Lpa\SiriusLpa;
use App\Service\Lpa\SiriusLpaManager;
use App\Service\Lpa\SiriusPerson;
use App\Service\ViewerCodes\ViewerCodeService;
use App\Value\LpaUid;
use DateInterval;
use DateTime;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Promise\Utils;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

#[CoversClass(SiriusLpaManager::class)]
class SiriusLpaManagerTest extends TestCase
{
    use ProphecyTrait;

    private UserLpaActorMapInterface|ObjectProphecy $userLpaActorMapInterfaceProphecy;
    private LpasInterface|ObjectProphecy $lpasInterfaceProphecy;
    private ViewerCodesInterface|ObjectProphecy $viewerCodesInterfaceProphecy;
    private InstructionsAndPreferencesImagesInterface|ObjectProphecy $iapRepositoryProphecy;
    private ViewerCodeActivityInterface|ObjectProphecy $viewerCodeActivityInterfaceProphecy;
    private ResolveActor|ObjectProphecy $resolveActorProphecy;
    private IsValidLpa|ObjectProphecy $isValidLpaProphecy;
    private FilterActiveActors|ObjectProphecy $filterActiveActorProphecy;
    private FeatureEnabled|ObjectProphecy $featureEnabledProphecy;
    private RejectInvalidLpa|ObjectProphecy $rejectInvalidLpaProphecy;
    private LoggerInterface|ObjectProphecy $loggerProphecy;
    private SessionLpaCacheInterface&Stub $sessionLpaCache;
    private ViewerCodeService&MockObject $viewerCodeService;

    public function setUp(): void
    {
        $this->userLpaActorMapInterfaceProphecy    = $this->prophesize(UserLpaActorMapInterface::class);
        $this->lpasInterfaceProphecy               = $this->prophesize(LpasInterface::class);
        $this->viewerCodesInterfaceProphecy        = $this->prophesize(ViewerCodesInterface::class);
        $this->viewerCodeActivityInterfaceProphecy = $this->prophesize(ViewerCodeActivityInterface::class);
        $this->iapRepositoryProphecy               =
            $this->prophesize(InstructionsAndPreferencesImagesInterface::class);
        $this->resolveActorProphecy                = $this->prophesize(ResolveActor::class);
        $this->isValidLpaProphecy                  = $this->prophesize(IsValidLpa::class);
        $this->filterActiveActorsProphecy          = $this->prophesize(FilterActiveActors::class);
        $this->featureEnabledProphecy              = $this->prophesize(FeatureEnabled::class);
        $this->rejectInvalidLpaProphecy            = $this->prophesize(RejectInvalidLpa::class);
        $this->loggerProphecy                      = $this->prophesize(LoggerInterface::class);
        $this->sessionLpaCache                     = $this->createStub(SessionLpaCacheInterface::class);
        $this->viewerCodeService                   = $this->createMock(ViewerCodeService::class);
        $this->sessionLpaCache->method('lookupAsync')->willReturnCallback(
            static fn (
                array $uids,
                ?string $sessionId,
                callable $lookup,
                ?callable $onLpa = null,
            ): PromiseInterface => $lookup(array_values($uids), $onLpa),
        );
    }

    private function getLpaService(): SiriusLpaManager
    {
        return new SiriusLpaManager(
            $this->userLpaActorMapInterfaceProphecy->reveal(),
            $this->lpasInterfaceProphecy->reveal(),
            $this->viewerCodesInterfaceProphecy->reveal(),
            $this->viewerCodeActivityInterfaceProphecy->reveal(),
            $this->iapRepositoryProphecy->reveal(),
            $this->resolveActorProphecy->reveal(),
            $this->isValidLpaProphecy->reveal(),
            $this->filterActiveActorsProphecy->reveal(),
            $this->rejectInvalidLpaProphecy->reveal(),
            $this->loggerProphecy->reveal(),
            $this->sessionLpaCache,
            $this->viewerCodeService,
        );
    }

    #[Test]
    public function can_get_by_id(): void
    {
        $testUid = new LpaUid('700012349874');

        $lpaResponse = new Lpa(
            new SiriusLpa(
                [
                    'attorneys'         => [
                        [
                            'id'           => 1,
                            'firstname'    => 'A',
                            'surname'      => 'B',
                            'systemStatus' => true,
                        ],
                        [
                            'id'           => 2,
                            'firstname'    => 'A',
                            'surname'      => 'B',
                            'systemStatus' => false,
                        ],
                        [
                            'id'           => 3,
                            'firstname'    => 'A',
                            'systemStatus' => true,
                        ],
                        [
                            'id'           => 4,
                            'surname'      => 'B',
                            'systemStatus' => true,
                        ],
                        [
                            'id'           => 5,
                            'systemStatus' => true,
                        ],
                    ],
                    'trustCorporations' => [
                        new SiriusPerson(
                            [
                                'id'           => 6,
                                'companyName'  => 'XYZ Ltd',
                                'systemStatus' => true,
                            ],
                            $this->loggerProphecy->reveal(),
                        ),
                    ],
                ],
                $this->loggerProphecy->reveal(),
            ),
            new DateTime()
        );

        $expectedLpaResponse = new Lpa(
            new SiriusLpa(
                [
                    'attorneys'         => [
                        [
                            'id'           => 1,
                            'firstname'    => 'A',
                            'surname'      => 'B',
                            'systemStatus' => true,
                        ],
                        [
                            'id'           => 3,
                            'firstname'    => 'A',
                            'systemStatus' => true,
                        ],
                        [
                            'id'           => 4,
                            'surname'      => 'B',
                            'systemStatus' => true,
                        ],
                    ],
                    'trustCorporations' => [
                        new SiriusPerson(
                            [
                                'id'           => 6,
                                'companyName'  => 'XYZ Ltd',
                                'systemStatus' => true,
                            ],
                            $this->loggerProphecy->reveal(),
                        ),
                    ],
                ],
                $this->loggerProphecy->reveal(),
            ),
            $lpaResponse->getLookupTime()
        );

        $service = $this->getLpaService();

        $this->lpasInterfaceProphecy->get((string)$testUid)->willReturn($lpaResponse);

        $this->filterActiveActorsProphecy
            ->__invoke($lpaResponse->getData())
            ->willReturn($expectedLpaResponse->getData());

        $result = $service->getByUid($testUid);

        $this->assertEquals($expectedLpaResponse, $result);
    }

    //-------------------------------------------------------------------------
    // Test getByUserLpaActorToken()

    private function init_valid_user_token_test($validState = true): stdClass
    {
        $t = new stdClass();

        $t->Token     = 'test-token';
        $t->UserId    = 'test-user-id';
        $t->SiriusUid = 'test-sirius-uid';
        $t->ActorId   = '1';
        $t->Lpa       = new Lpa(
            new SiriusLpa(
                [
                    'uId'               => $t->SiriusUid,
                    'status'            => 'Registered',
                    'attorneys'         => [
                        [
                            'id'           => $t->ActorId,
                            'firstname'    => 'Test',
                            'surname'      => 'Test',
                            'systemStatus' => true,
                        ],
                    ],
                    'trustCorporations' => [],
                ],
                $this->loggerProphecy->reveal(),
            ),
            new DateTime()
        );

        $this->userLpaActorMapInterfaceProphecy->get($t->Token)->willReturn([
            'Id'        => $t->Token,
            'UserId'    => $t->UserId,
            'SiriusUid' => $t->SiriusUid,
            'ActorId'   => $t->ActorId,
        ]);

        $this->lpasInterfaceProphecy->get($t->SiriusUid)->willReturn($t->Lpa);

        $this->filterActiveActorsProphecy
            ->__invoke($t->Lpa->getData())
            ->willReturn($t->Lpa->getData());

        // resolves LPA actor as primary attorney
        $this->resolveActorProphecy
            ->__invoke($t->Lpa->getData(), $t->ActorId)
            ->willReturn(
                new LpaActor(
                    [
                        'id'           => $t->ActorId,
                        'firstname'    => 'Test',
                        'surname'      => 'Test',
                        'systemStatus' => true,
                    ],
                    ActorType::ATTORNEY
                ),
            );

        // check valid lpa
        $this->isValidLpaProphecy->__invoke(
            $t->Lpa->getData()
        )->willReturn($validState);

        return $t;
    }

    //-------------------------------------------------------------------------
    // Test getByUserLpaActorToken()

    private function init_valid_user_token_active_and_inactive_actor(): stdClass
    {
        $t = new stdClass();

        $t->Token       = 'test-token';
        $t->UserId      = 'test-user-id';
        $t->SiriusUid   = 'test-sirius-uid';
        $t->ActorId     = 1;
        $t->Lpa         = new Lpa(
            new SiriusLpa(
                [
                    'uId'               => $t->SiriusUid,
                    'status'            => 'Registered',
                    'attorneys'         => [
                        [
                            'id'           => $t->ActorId,
                            'firstname'    => 'Test',
                            'surname'      => 'Test',
                            'systemStatus' => true,
                        ],
                        [
                            'id'           => 2,
                            'firstname'    => 'Test',
                            'surname'      => 'Test',
                            'systemStatus' => false,
                        ],
                    ],
                    'trustCorporations' => [],
                ],
                $this->loggerProphecy->reveal(),
            ),
            new DateTime(),
        );
        $t->filteredLpa = new SiriusLpa(
            [
                'uId'               => $t->SiriusUid,
                'status'            => 'Registered',
                'attorneys'         => [
                    [
                        'id'           => $t->ActorId,
                        'firstname'    => 'Test',
                        'surname'      => 'Test',
                        'systemStatus' => true,
                    ],
                ],
                'trustCorporations' => [],
            ],
            $this->loggerProphecy->reveal(),
        );

        $this->userLpaActorMapInterfaceProphecy->get($t->Token)
            ->willReturn([
                'Id'        => $t->Token,
                'UserId'    => $t->UserId,
                'SiriusUid' => $t->SiriusUid,
                'ActorId'   => $t->ActorId,
            ]);

        $this->lpasInterfaceProphecy->get($t->SiriusUid)->willReturn($t->Lpa);

        $this->filterActiveActorsProphecy
            ->__invoke($t->Lpa->getData())
            ->willReturn($t->filteredLpa);

        // resolves LPA actor as primary attorney
        $this->resolveActorProphecy
            ->__invoke($t->filteredLpa, (string) $t->ActorId)
            ->willReturn(
                new LpaActor(
                    [
                        'id'           => $t->ActorId,
                        'firstname'    => 'Test',
                        'surname'      => 'Test',
                        'systemStatus' => true,
                    ],
                    ActorType::ATTORNEY
                )
            );

        // check valid lpa
        $this->isValidLpaProphecy->__invoke(
            $t->filteredLpa
        )->willReturn(true);

        return $t;
    }

    #[Test]
    public function can_get_by_user_token(): void
    {
        $t = $this->init_valid_user_token_test();

        $service = $this->getLpaService();

        $result = $service->getByUserLpaActorToken($t->Token, (string) $t->UserId);

        $this->assertNotNull($result);
        $this->assertEquals($t->Token, $result->userLpaActorToken);
        $this->assertEquals($t->Lpa->getLookupTime(), $result->lookupDateTime);
        $this->assertEquals(
            new LpaActor(
                [
                    'id'           => $t->ActorId,
                    'firstname'    => 'Test',
                    'surname'      => 'Test',
                    'systemStatus' => true,
                ],
                ActorType::ATTORNEY
            ),
            $result->actor,
        );
        $this->assertEquals(
            new SiriusLpa(
                [
                    'uId'               => $t->SiriusUid,
                    'status'            => 'Registered',
                    'attorneys'         => [
                        [
                            'id'           => $t->ActorId,
                            'firstname'    => 'Test',
                            'surname'      => 'Test',
                            'systemStatus' => true,
                        ],
                    ],
                    'trustCorporations' => [],
                ],
                $this->loggerProphecy->reveal(),
            ),
            $result->lpa
        );
    }

    #[Test]
    public function can_get_by_user_token_with_an_active_and_inactive_actor(): void
    {
        $t = $this->init_valid_user_token_active_and_inactive_actor();

        $service = $this->getLpaService();

        $result = $service->getByUserLpaActorToken($t->Token, (string) $t->UserId);

        $this->assertNotNull($result);
        $this->assertNotNull($result->actor);
    }

    /**
     * UML-4260 The recorded actor is not resolvable (may have been removed from LPA)
     */
    #[Test]
    public function can_get_by_user_token_with_an_inactive_actor(): void
    {
        $t = $this->init_valid_user_token_active_and_inactive_actor();

        // resolves LPA actor as primary attorney
        $this->resolveActorProphecy
            ->__invoke($t->filteredLpa, (string) $t->ActorId)
            ->willReturn(null);

        $service = $this->getLpaService();

        $result = $service->getByUserLpaActorToken($t->Token, (string) $t->UserId);

        $this->assertNotNull($result);
        $this->assertNull($result->actor);
    }

    #[Test]
    public function cannot_get_by_user_token_with_invalid_userid(): void
    {
        $t = $this->init_valid_user_token_test();

        $service = $this->getLpaService();

        $this->expectException(NotFoundException::class);
        $service->getByUserLpaActorToken($t->Token, (string) 123);
    }

    #[Test]
    public function cannot_get_by_user_token_with_invalid_sirius_uid(): void
    {
        $t = $this->init_valid_user_token_test();

        // Don't return an LPA.
        $this->lpasInterfaceProphecy->get($t->SiriusUid)->willReturn(null);

        $service = $this->getLpaService();

        $this->expectException(NotFoundException::class);
        $service->getByUserLpaActorToken($t->Token, (string) $t->UserId);
    }

    #[Test]
    public function cannot_get_by_user_token_when_not_valid_lpa(): void
    {
        $t = $this->init_valid_user_token_test(false);

        $service = $this->getLpaService();

        $result = $service->getByUserLpaActorToken($t->Token, (string) $t->UserId);

        $this->assertEmpty($result);
    }

    //-------------------------------------------------------------------------
    // Test getAllForUser()

    private function init_valid_get_all_users(bool $includeActivated)
    {
        $t = new stdClass();

        $t->UserId = 'test-user-id';

        $t->mapResults = [
            [
                'Id'        => 'token-1',
                'SiriusUid' => 'uid-1',
                'ActorId'   => 1,
                'Added'     => new DateTime('now'),
            ],
            [
                'Id'        => 'token-2',
                'SiriusUid' => 'uid-2',
                'ActorId'   => 2,
                'Added'     => new DateTime('now'),
            ],
            [
                'Id'         => 'token-3',
                'SiriusUid'  => 'uid-3',
                'ActorId'    => 3,
                'ActivateBy' => (new DateTime('now'))->add(new DateInterval('P1Y'))->getTimeStamp(),
                'Added'      => new DateTime('now'),
            ],
            [
                'Id'      => 'token-4',
                'LpaUid'  => 'M-uid-1',
                'ActorId' => 4,
                'Added'   => new DateTime('now'),
            ],
        ];

        $t->lpaResults = [
            'uid-1' => new Lpa(
                new SiriusLpa(
                    [
                        'uId'    => 'uid-1',
                        'status' => 'Registered',
                    ],
                    $this->loggerProphecy->reveal(),
                ),
                new DateTime(),
            ),
            'uid-2' => new Lpa(
                new SiriusLpa(
                    [
                        'uId'    => 'uid-2',
                        'status' => 'Registered',
                    ],
                    $this->loggerProphecy->reveal(),
                ),
                new DateTime()
            ),
        ];

        $this->userLpaActorMapInterfaceProphecy->getByUserId($t->UserId)->willReturn($t->mapResults);

        $this->lpasInterfaceProphecy
            ->lookupAsync(['uid-1', 'uid-2'], null)
            ->willReturn(Create::promiseFor($t->lpaResults));

        // check valid lpa
        $this->isValidLpaProphecy->__invoke(
            $t->lpaResults['uid-1']->getData()
        )->willReturn(true);

        // check valid lpa
        $this->isValidLpaProphecy->__invoke(
            $t->lpaResults['uid-2']->getData()
        )->willReturn(true);

        if ($includeActivated) {
            $t->lpaResults['uid-3'] = new Lpa(
                new SiriusLpa(
                    [
                        'status' => 'Registered',
                        'uId'    => 'uid-3',
                    ],
                    $this->loggerProphecy->reveal(),
                ),
                new DateTime(),
            );
            $this->lpasInterfaceProphecy
                ->lookupAsync(['uid-1', 'uid-2', 'uid-3'], null)
                ->willReturn(Create::promiseFor($t->lpaResults));

            // check valid lpa
            $this->isValidLpaProphecy->__invoke(
                $t->lpaResults['uid-3']->getData()
            )->willReturn(true);
        }

        return $t;
    }

    #[Test]
    public function can_get_all_lpas_for_user(): void
    {
        $t = $this->init_valid_get_all_users(false);

        $service = $this->getLpaService();

        $result = $service->getAllActiveForUser($t->UserId);

        $this->assertIsArray($result);
        $this->assertCount(2, $result);

        $result = array_pop($result);

        //---

        $this->assertIsArray($result);
        $this->assertArrayHasKey('user-lpa-actor-token', $result);
        $this->assertArrayHasKey('date', $result);
        $this->assertArrayHasKey('actor', $result);
        $this->assertArrayHasKey('lpa', $result);

        $lpa = array_pop($t->lpaResults);
        array_pop($t->mapResults); //discard the first modernise lpa (No Sirius uid)
        array_pop($t->mapResults); //discard the second lpa with TTL
        $map = array_pop($t->mapResults);

        $this->assertEquals($map['Id'], $result['user-lpa-actor-token']);
        $this->assertEquals($lpa->getLookupTime()->getTimestamp(), strtotime($result['date']));
        $this->assertEquals(null, $result['actor']);    // We're expecting no actor to have been found
        $this->assertEquals($lpa->getData(), $result['lpa']);
    }

    #[Test]
    public function can_get_all_lpas_for_user_including_not_activated(): void
    {
        $t = $this->init_valid_get_all_users(true);

        $service = $this->getLpaService();

        $result = $service->getAllForUser($t->UserId);

        $this->assertIsArray($result);
        $this->assertCount(3, $result);

        $result = array_pop($result);

        //---

        $this->assertIsArray($result);
        $this->assertArrayHasKey('user-lpa-actor-token', $result);
        $this->assertArrayHasKey('date', $result);
        $this->assertArrayHasKey('actor', $result);
        $this->assertArrayHasKey('lpa', $result);

        $lpa = array_pop($t->lpaResults);
        array_pop($t->mapResults); //discard the first modernise lpa (No Sirius uid)
        $map = array_pop($t->mapResults);

        $this->assertEquals($map['Id'], $result['user-lpa-actor-token']);
        $this->assertEquals($lpa->getLookupTime()->getTimestamp(), strtotime($result['date']));
        $this->assertEquals(null, $result['actor']);    // We're expecting no actor to have been found
        $this->assertEquals($lpa->getData(), $result['lpa']);
    }

    #[Test]
    public function cannot_get_all_lpas_for_user_when_no_maps_found(): void
    {
        $t = $this->init_valid_get_all_users(false);

        $service = $this->getLpaService();

        $this->userLpaActorMapInterfaceProphecy->getByUserId($t->UserId)->willReturn([]);

        $result = $service->getAllActiveForUser($t->UserId);

        $this->assertIsArray($result);
        $this->assertCount(0, $result);
    }

    //-------------------------------------------------------------------------
    // Test getByViewerCode()

    private function init_valid_get_by_viewer_account()
    {
        $t = new stdClass();

        $t->ViewerCode   = 'test-viewer-code';
        $t->Organisation = 'test-organisation';
        $t->DonorSurname = 'test-donor-surename';
        $t->SiriusUid    = '700000000001';
        $t->Expires      = new DateTime('+1 hour');

        $t->Lpa = new Lpa(
            new SiriusLpa(
                [
                    'uId'                        => $t->SiriusUid,
                    'donor'                      => [
                        'surname' => $t->DonorSurname,
                    ],
                    'attorneys'                  => [],
                    'trustCorporations'          => [],
                    'applicationHasGuidance'     => true,
                    'applicationHasRestrictions' => true,
                ],
                $this->loggerProphecy->reveal(),
            ),
            new DateTime()
        );


        $this->viewerCodesInterfaceProphecy->get($t->ViewerCode)->willReturn([
            'ViewerCode'   => $t->ViewerCode,
            'SiriusUid'    => $t->SiriusUid,
            'Expires'      => $t->Expires,
            'Organisation' => $t->Organisation,
        ]);

        $this->lpasInterfaceProphecy->get($t->SiriusUid)->willReturn($t->Lpa);

        $this->filterActiveActorsProphecy
            ->__invoke($t->Lpa->getData())
            ->willReturn($t->Lpa->getData());

        $this->iapRepositoryProphecy
            ->getInstructionsAndPreferencesImages((int) $t->SiriusUid)
            ->willReturn(
                new InstructionsAndPreferencesImages(
                    (int) $t->SiriusUid,
                    InstructionsAndPreferencesImagesResult::COLLECTION_COMPLETE,
                    [],
                )
            );

        return $t;
    }

    #[Test]
    public function can_get_lpa_by_viewer_code_no_logging(): void
    {
        $t = $this->init_valid_get_by_viewer_account();

        $service = $this->getLpaService();

        //---

        // This should NOT be called when organisation is null.
        $this->viewerCodeActivityInterfaceProphecy->recordSuccessfulLookupActivity(
            Argument::any(),
        )->shouldNotBeCalled();

        //---

        $result = $service->getByViewerCode($t->ViewerCode, $t->DonorSurname, null);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('expires', $result);
        $this->assertArrayHasKey('date', $result);
        $this->assertArrayHasKey('organisation', $result);
        $this->assertArrayHasKey('lpa', $result);

        $this->assertEquals($t->Lpa->getLookupTime()->getTimestamp(), strtotime($result['date']));
        $this->assertEquals($t->Expires->getTimestamp(), strtotime($result['expires']));

        $this->assertEquals($t->Organisation, $result['organisation']);
        $this->assertEquals($t->Lpa->getData(), $result['lpa']);
    }

    #[Test]
    public function can_get_lpa_by_viewer_code_with_logging(): void
    {
        $t = $this->init_valid_get_by_viewer_account();

        $service = $this->getLpaService();

        //---

        // This should be called when organisation is provided
        $this->viewerCodeActivityInterfaceProphecy->recordSuccessfulLookupActivity(
            $t->ViewerCode,
            $t->Organisation
        )->shouldBeCalled();

        //---

        $result = $service->getByViewerCode($t->ViewerCode, $t->DonorSurname, $t->Organisation);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('expires', $result);
        $this->assertArrayHasKey('date', $result);
        $this->assertArrayHasKey('organisation', $result);
        $this->assertArrayHasKey('lpa', $result);

        $this->assertEquals($t->Lpa->getLookupTime()->getTimestamp(), strtotime($result['date']));
        $this->assertEquals($t->Expires->getTimestamp(), strtotime($result['expires']));

        $this->assertEquals($t->Organisation, $result['organisation']);
        $this->assertEquals($t->Lpa->getData(), $result['lpa']);
    }

    #[Test]
    public function cannot_get_lpa_by_missing_viewer_code(): void
    {
        $t = $this->init_valid_get_by_viewer_account();

        $service = $this->getLpaService();

        // Change this to return null
        $this->viewerCodesInterfaceProphecy->get($t->ViewerCode)->willReturn(null)->shouldBeCalled();

        $this->expectException(NotFoundException::class);
        $result = $service->getByViewerCode($t->ViewerCode, $t->DonorSurname, null);
    }

    #[Test]
    public function cannot_get_missing_lpa_by_viewer_code(): void
    {
        $t = $this->init_valid_get_by_viewer_account();

        $service = $this->getLpaService();

        // Change this to return null
        $this->lpasInterfaceProphecy->get($t->SiriusUid)->willReturn(null)->shouldBeCalled();

        $this->expectException(NotFoundException::class);
        $result = $service->getByViewerCode($t->ViewerCode, $t->DonorSurname, null);
    }

    #[Test]
    public function cannot_get_lpa_by_viewer_code_with_missing_expiry(): void
    {
        $t = $this->init_valid_get_by_viewer_account();

        $service = $this->getLpaService();

        $viewerCodeData = [
            'ViewerCode'   => $t->ViewerCode,
            'SiriusUid'    => $t->SiriusUid,
            'Organisation' => $t->Organisation,
        ];

        //---

        $this->viewerCodesInterfaceProphecy
            ->get($t->ViewerCode)
            ->willReturn($viewerCodeData);

        $this->rejectInvalidLpaProphecy
            ->__invoke($t->Lpa, $t->ViewerCode, $t->DonorSurname, $viewerCodeData)
            ->willThrow(new MissingCodeExpiryException());

        //---

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('Missing code expiry data in Dynamo response');

        $service->getByViewerCode($t->ViewerCode, $t->DonorSurname, null);
    }

    #[Test]
    public function cannot_get_lpa_by_viewer_code_when_rejected(): void
    {
        $t = $this->init_valid_get_by_viewer_account();

        $service = $this->getLpaService();

        //---

        $viewerCodeData = [
            'ViewerCode'   => $t->ViewerCode,
            'SiriusUid'    => $t->SiriusUid,
            'Expires'      => new DateTime('1 hour'),
            'Cancelled'    => true,
            'Organisation' => $t->Organisation,
        ];

        $this->viewerCodesInterfaceProphecy
            ->get($t->ViewerCode)
            ->willReturn($viewerCodeData);

        $this->rejectInvalidLpaProphecy
            ->__invoke($t->Lpa, $t->ViewerCode, $t->DonorSurname, $viewerCodeData)
            ->willThrow(new RuntimeException('Share code blah'));

        //---

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Share code blah');

        $service->getByViewerCode($t->ViewerCode, $t->DonorSurname, null);
    }

    #[Test]
    public function lpa_fetched_by_viewer_code_contains_instructions_and_preferences_data(): void
    {
        $t = $this->init_valid_get_by_viewer_account();

        $service = $this->getLpaService();

        $result = $service->getByViewerCode($t->ViewerCode, $t->DonorSurname, null);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('iap', $result);

        $this->assertEquals((int) $t->SiriusUid, $result['iap']->uId);
    }

    #[Test]
    public function will_return_empty_lpa_array_when_status_invalid(): void
    {
        $t = $this->init_valid_user_token_test();

        // check valid lpa and returns false
        $this->isValidLpaProphecy->__invoke(
            $t->Lpa->getData()
        )->willReturn(false);

        $service = $this->getLpaService();

        $this->expectException(NotFoundException::class);
        $service->getByUserLpaActorToken($t->Token, $t->SiriusUid);
    }

    #[Test]
    public function it_should_fetch_viewer_codes_once_for_each_valid_lpa(): void
    {
        $validLpa    = new Lpa(
            new SiriusLpa(['uId' => 'uid-1', 'status' => 'Registered'], $this->loggerProphecy->reveal()),
            new DateTime(),
        );
        $invalidLpa  = new Lpa(
            new SiriusLpa(['uId' => 'uid-2', 'status' => 'Pending'], $this->loggerProphecy->reveal()),
            new DateTime(),
        );
        $viewerCodes = [
            'viewerCodes'     => [['ViewerCode' => 'code']],
            'activeCodeCount' => 1,
        ];

        $this->userLpaActorMapInterfaceProphecy
            ->getByUserId('user-id')
            ->willReturn([
                [
                    'Id'        => 'token-1',
                    'SiriusUid' => 'uid-1',
                    'ActorId'   => 1,
                    'Added'     => new DateTime(),
                ],
                [
                    'Id'        => 'token-2',
                    'SiriusUid' => 'uid-1',
                    'ActorId'   => 2,
                    'Added'     => new DateTime(),
                ],
                [
                    'Id'        => 'token-3',
                    'SiriusUid' => 'uid-2',
                    'ActorId'   => 3,
                    'Added'     => new DateTime(),
                ],
            ]);
        $this->isValidLpaProphecy->__invoke($validLpa->getData())->willReturn(true);
        $this->isValidLpaProphecy->__invoke($invalidLpa->getData())->willReturn(false);

        // Behaves as a session cache hit for every uid, invoking the callback for each
        $this->sessionLpaCache = $this->createStub(SessionLpaCacheInterface::class);
        $this->sessionLpaCache
            ->method('lookupAsync')
            ->willReturnCallback(
                static function (
                    array $uids,
                    ?string $sessionId,
                    callable $lookup,
                    callable $onLpa,
                ) use (
                    $validLpa,
                    $invalidLpa,
                ): PromiseInterface {
                    $callbacks = [
                        $onLpa($validLpa, 'uid-1'),
                        $onLpa($validLpa, 'uid-1'),
                        $onLpa($invalidLpa, 'uid-2'),
                    ];

                    return Utils::all($callbacks)
                        ->then(fn (): array => ['uid-1' => $validLpa, 'uid-2' => $invalidLpa]);
                },
            );

        $this->viewerCodeService
            ->expects($this->once())
            ->method('getCodesForLpaAsync')
            ->with(new LpaUid('uid-1'))
            ->willReturn(Create::promiseFor($viewerCodes));

        $result = $this->getLpaService()->getAllActiveForUser('user-id', 'session-id', true);

        $this->assertSame(['token-1', 'token-2'], array_keys($result));
        $this->assertSame($viewerCodes['viewerCodes'], $result['token-1']['viewerCodes']);
        $this->assertSame(1, $result['token-1']['activeCodeCount']);
        $this->assertSame($viewerCodes['viewerCodes'], $result['token-2']['viewerCodes']);
        $this->assertSame(1, $result['token-2']['activeCodeCount']);
    }
}
