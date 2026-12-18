<?php

declare(strict_types=1);

namespace AppTest\Service\ViewerCodes;

use App\DataAccess\Repository\KeyCollisionException;
use App\DataAccess\Repository\PaperVerificationCodesInterface;
use App\DataAccess\Repository\Response\PaperVerificationCodeExpiry;
use App\DataAccess\Repository\Response\UpstreamResponse;
use App\DataAccess\Repository\UserLpaActorMapInterface;
use App\DataAccess\Repository\ViewerCodeActivityInterface;
use App\DataAccess\Repository\ViewerCodesInterface;
use App\Service\ViewerCodes\ViewerCodeService;
use App\Value\LpaUid;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use GuzzleHttp\Promise\Create;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(ViewerCodeService::class)]
class ViewerCodeServiceTest extends TestCase
{
    use ProphecyTrait;

    #[Test]
    public function it_ca_be_instantiated(): void
    {
        $viewerCodeRepoProphecy         = $this->prophesize(ViewerCodesInterface::class);
        $viewerCodeActivityRepoProphecy = $this->prophesize(ViewerCodeActivityInterface::class);
        $userActorLpaRepoProphecy       = $this->prophesize(UserLpaActorMapInterface::class);
        $paperVerificationCodesProphecy = $this->prophesize(PaperVerificationCodesInterface::class);
        $loggerProphecy                 = $this->prophesize(LoggerInterface::class);

        $service = new ViewerCodeService(
            $viewerCodeRepoProphecy->reveal(),
            $viewerCodeActivityRepoProphecy->reveal(),
            $userActorLpaRepoProphecy->reveal(),
            $paperVerificationCodesProphecy->reveal(),
            $loggerProphecy->reveal(),
            $this->createStub(ClockInterface::class),
        );

        $this->assertInstanceOf(ViewerCodeService::class, $service);
    }

    #[Test]
    public function it_will_make_a_new_viewer_code_for_a_Sirius_lpa(): void
    {
        // code will expire 50 days from midnight of the day the test runs
        $codeExpiry = new DateTime(
            '23:59:59 +50 days',                // Set to the last moment of the day, x days from now.
            new DateTimeZone('Europe/London')   // Ensures we compensate for GMT vs BST.
        );

        $viewerCodeRepoProphecy = $this->prophesize(ViewerCodesInterface::class);
        $viewerCodeRepoProphecy
            ->add(
                Argument::type('string'),
                'id',
                new LpaUid('700000000047'),
                $codeExpiry,
                'token name',
                '1234'
            )
            ->shouldBeCalled();

        $viewerCodeActivityRepoProphecy = $this->prophesize(ViewerCodeActivityInterface::class);

        $userActorLpaRepoProphecy = $this->prophesize(UserLpaActorMapInterface::class);
        $userActorLpaRepoProphecy
            ->get('user_actor_lpa_token')
            ->shouldBeCalled()
            ->willReturn(
                [
                    'Id'        => 'id',
                    'UserId'    => 'user_id',
                    'SiriusUid' => '700000000047',
                    'ActorId'   => 1234,
                ]
            );

        $paperVerificationCodesProphecy = $this->prophesize(PaperVerificationCodesInterface::class);
        $loggerProphecy                 = $this->prophesize(LoggerInterface::class);

        $service = new ViewerCodeService(
            $viewerCodeRepoProphecy->reveal(),
            $viewerCodeActivityRepoProphecy->reveal(),
            $userActorLpaRepoProphecy->reveal(),
            $paperVerificationCodesProphecy->reveal(),
            $loggerProphecy->reveal(),
            $this->createStub(ClockInterface::class),
        );

        $result = $service->addCode('user_actor_lpa_token', 'user_id', 'token name');

        $this->assertIsArray($result);
        $this->assertArrayHasKey('code', $result);
        $this->assertArrayHasKey('expires', $result);
        $this->assertArrayHasKey('organisation', $result);
        $this->assertEquals('token name', $result['organisation']);
    }

    #[Test]
    public function it_will_make_a_new_viewer_code_for_a_data_store_lpa(): void
    {
        // code will expire 50 days from midnight of the day the test runs
        $codeExpiry = new DateTime(
            '23:59:59 +50 days',                // Set to the last moment of the day, x days from now.
            new DateTimeZone('Europe/London')   // Ensures we compensate for GMT vs BST.
        );

        $viewerCodeRepoProphecy = $this->prophesize(ViewerCodesInterface::class);
        $viewerCodeRepoProphecy
            ->add(
                Argument::type('string'),
                'id',
                Argument::that(fn (LpaUid $value) => $value->getLpaUid() === 'M-XXXX-1212-ZZZZ'),
                $codeExpiry,
                'token name',
                '1234'
            )
            ->shouldBeCalled();

        $viewerCodeActivityRepoProphecy = $this->prophesize(ViewerCodeActivityInterface::class);

        $userActorLpaRepoProphecy = $this->prophesize(UserLpaActorMapInterface::class);
        $userActorLpaRepoProphecy
            ->get('user_actor_lpa_token')
            ->shouldBeCalled()
            ->willReturn(
                [
                    'Id'      => 'id',
                    'UserId'  => 'user_id',
                    'LpaUid'  => 'M-XXXX-1212-ZZZZ',
                    'ActorId' => '1234',
                ]
            );

        $paperVerificationCodesProphecy = $this->prophesize(PaperVerificationCodesInterface::class);
        $loggerProphecy                 = $this->prophesize(LoggerInterface::class);

        $service = new ViewerCodeService(
            $viewerCodeRepoProphecy->reveal(),
            $viewerCodeActivityRepoProphecy->reveal(),
            $userActorLpaRepoProphecy->reveal(),
            $paperVerificationCodesProphecy->reveal(),
            $loggerProphecy->reveal(),
            $this->createStub(ClockInterface::class),
        );

        $result = $service->addCode('user_actor_lpa_token', 'user_id', 'token name');

        $this->assertIsArray($result);
        $this->assertArrayHasKey('code', $result);
        $this->assertArrayHasKey('expires', $result);
        $this->assertArrayHasKey('organisation', $result);
        $this->assertEquals('token name', $result['organisation']);
    }

    #[Test]
    public function it_wont_create_a_code_if_user_does_not_match(): void
    {
        $viewerCodeRepoProphecy         = $this->prophesize(ViewerCodesInterface::class);
        $viewerCodeActivityRepoProphecy = $this->prophesize(ViewerCodeActivityInterface::class);
        $userActorLpaRepoProphecy       = $this->prophesize(UserLpaActorMapInterface::class);

        $userActorLpaRepoProphecy
            ->get('user_actor_lpa_token')
            ->shouldBeCalled()
            ->willReturn(
                [
                    'Id'        => 'id',
                    'UserId'    => 'another_user_id',
                    'SiriusUid' => '700000000047',
                ]
            );

        $paperVerificationCodesProphecy = $this->prophesize(PaperVerificationCodesInterface::class);
        $loggerProphecy                 = $this->prophesize(LoggerInterface::class);

        $service = new ViewerCodeService(
            $viewerCodeRepoProphecy->reveal(),
            $viewerCodeActivityRepoProphecy->reveal(),
            $userActorLpaRepoProphecy->reveal(),
            $paperVerificationCodesProphecy->reveal(),
            $loggerProphecy->reveal(),
            $this->createStub(ClockInterface::class),
        );

        $result = $service->addCode('user_actor_lpa_token', 'user_id', 'token name');

        $this->assertNull($result);
    }

    #[Test]
    public function it_will_generate_codes_until_a_new_one_is_found(): void
    {
        $callCount              = 0;
        $viewerCodeRepoProphecy = $this->prophesize(ViewerCodesInterface::class);
        $viewerCodeRepoProphecy
            ->add(
                Argument::type('string'),
                'id',
                new LpaUid('700000000047'),
                Argument::type(DateTime::class),
                'token name',
                '1234'
            )
            ->shouldBeCalledTimes(2)
            ->will(function () use (&$callCount) {
                if ($callCount >= 1) {
                    return;
                }

                $callCount++;
                throw new KeyCollisionException();
            });

        $viewerCodeActivityRepoProphecy = $this->prophesize(ViewerCodeActivityInterface::class);

        $userActorLpaRepoProphecy = $this->prophesize(UserLpaActorMapInterface::class);
        $userActorLpaRepoProphecy
            ->get('user_actor_lpa_token')
            ->shouldBeCalled()
            ->willReturn(
                [
                    'Id'        => 'id',
                    'UserId'    => 'user_id',
                    'SiriusUid' => '700000000047',
                    'ActorId'   => '1234',
                ]
            );

        $paperVerificationCodesProphecy = $this->prophesize(PaperVerificationCodesInterface::class);
        $loggerProphecy                 = $this->prophesize(LoggerInterface::class);

        $service = new ViewerCodeService(
            $viewerCodeRepoProphecy->reveal(),
            $viewerCodeActivityRepoProphecy->reveal(),
            $userActorLpaRepoProphecy->reveal(),
            $paperVerificationCodesProphecy->reveal(),
            $loggerProphecy->reveal(),
            $this->createStub(ClockInterface::class),
        );

        $result = $service->addCode('user_actor_lpa_token', 'user_id', 'token name');

        $this->assertTrue($callCount > 0);
    }

    #[Test]
    public function it_will_cancel_any_pvcs_when_creating_a_data_store_lpa_code(): void
    {
        // code will expire 50 days from midnight of the day the test runs
        $codeExpiry = new DateTime(
            '23:59:59 +50 days',                // Set to the last moment of the day, x days from now.
            new DateTimeZone('Europe/London')   // Ensures we compensate for GMT vs BST.
        );

        $viewerCodeRepoProphecy = $this->prophesize(ViewerCodesInterface::class);
        $viewerCodeRepoProphecy
            ->add(
                Argument::type('string'),
                'id',
                Argument::that(fn (LpaUid $value) => $value->getLpaUid() === 'M-XXXX-1212-ZZZZ'),
                $codeExpiry,
                'token name',
                '1234'
            )
            ->shouldBeCalled();

        $viewerCodeActivityRepoProphecy = $this->prophesize(ViewerCodeActivityInterface::class);

        $userActorLpaRepoProphecy = $this->prophesize(UserLpaActorMapInterface::class);
        $userActorLpaRepoProphecy
            ->get('user_actor_lpa_token')
            ->shouldBeCalled()
            ->willReturn(
                [
                    'Id'                       => 'id',
                    'UserId'                   => 'user_id',
                    'LpaUid'                   => 'M-XXXX-1212-ZZZZ',
                    'ActorId'                  => '1234',
                    'HasPaperVerificationCode' => true,
                ]
            );
        $userActorLpaRepoProphecy
            ->removePaperVerificationCodeTag('id')
            ->shouldBeCalled()
            ->willReturn(
                [
                    'Id'      => 'id',
                    'UserId'  => 'user_id',
                    'LpaUid'  => 'M-XXXX-1212-ZZZZ',
                    'ActorId' => '1234',
                ]
            );

        $paperVerificationCodesProphecy = $this->prophesize(PaperVerificationCodesInterface::class);
        $paperVerificationCodesProphecy
            ->transitionToDigital(
                Argument::that(fn (LpaUid $value) => $value->getLpaUid() === 'M-XXXX-1212-ZZZZ'),
                '1234',
            )
            ->shouldBeCalled()
            ->willReturn(
                new UpstreamResponse(
                    new PaperVerificationCodeExpiry(new DateTimeImmutable('23:59:59 +50 days')),
                    new DateTimeImmutable('now'),
                )
            );

        $loggerProphecy = $this->prophesize(LoggerInterface::class);

        $service = new ViewerCodeService(
            $viewerCodeRepoProphecy->reveal(),
            $viewerCodeActivityRepoProphecy->reveal(),
            $userActorLpaRepoProphecy->reveal(),
            $paperVerificationCodesProphecy->reveal(),
            $loggerProphecy->reveal(),
            $this->createStub(ClockInterface::class),
        );

        $result = $service->addCode('user_actor_lpa_token', 'user_id', 'token name');

        $this->assertIsArray($result);
        $this->assertArrayHasKey('code', $result);
        $this->assertArrayHasKey('expires', $result);
        $this->assertArrayHasKey('organisation', $result);
        $this->assertEquals('token name', $result['organisation']);
    }

    #[Test]
    public function it_will_retrieve_codes_of_an_lpa(): void
    {
        $codeExpiry = new DateTimeImmutable(
            '23:59:59 +29 days',          // Set to the last moment of the day, x days from now.
            new DateTimeZone('Europe/London')   // Ensures we compensate for GMT vs BST.
        );

        $viewerCodes = [
            [   // a complete and unexpired historically created code that has been viewed
                'SiriusUid'    => '700000000047',
                'Added'        => (new DateTimeImmutable('-1 day'))->format('c'),
                'ViewerCode'   => 'abcdefghijkl',
                'Organisation' => 'My bank',
                'UserLpaActor' => '3f0455d4-611f-11ed-9b6a-0242ac120002',
                'Expires'      => $codeExpiry->format('c'),
                'CreatedBy'    => '',
            ],
            [   // a complete and valid code that has not been viewed and deleted from account
                'SiriusUid'    => '700000000047',
                'Added'        => (new DateTimeImmutable('-1 day'))->format('c'),
                'ViewerCode'   => '123456789101',
                'Organisation' => 'My gas company',
                'UserLpaActor' => '',
                'Expires'      => $codeExpiry->format('c'),
                'CreatedBy'    => '23',
            ],
            [   // a code that corresponds to a deleted lpa and deleted from account [UserLpaActor details removed]
                'SiriusUid'    => '700000000047',
                'Added'        => (new DateTimeImmutable('-1 day'))->format('c'),
                'ViewerCode'   => 'abcdefghijkl',
                'Organisation' => 'The council',
                'UserLpaActor' => '',
                'Expires'      => $codeExpiry->format('c'),
                'CreatedBy'    => '23',
            ],
            [   // a code that does not map to a user record (orphaned)
                'SiriusUid'    => '700000000047',
                'Added'        => (new DateTimeImmutable('-1 day'))->format('c'),
                'ViewerCode'   => 'asdfghjklzxc',
                'Organisation' => 'The council',
                'UserLpaActor' => '19d2d742-437e-438f-8f15-e43e658dcd5b',
                'Expires'      => $codeExpiry->format('c'),
                'CreatedBy'    => '',
            ],
        ];

        $activities = [
            [
                'ViewerCode' => 'abcdefghijkl',
                'Viewed'     => [
                    'Viewed'     => (new DateTimeImmutable('now'))->format('c'),
                    'ViewerCode' => 'abcdefghijkl',
                    'ViewedBy'   => 'Bank',
                ],
            ],
            [
                'ViewerCode' => '123456789101',
                'Viewed'     => false,
            ],
            [
                'ViewerCode' => 'asdfghjklzxc',
                'Viewed'     => false,
            ],
        ];

        $viewerCodeRepoProphecy = $this->prophesize(ViewerCodesInterface::class);
        $viewerCodeRepoProphecy
            ->getCodesByLpaId('700000000047')
            ->shouldBeCalled()
            ->willReturn($viewerCodes);

        // merge our two data fixtures like the repo does
        $mergedFixtures = array_reduce(
            $activities,
            function (array $codes, array $activity) {
                foreach ($codes as $index => $code) {
                    if ($code['ViewerCode'] === $activity['ViewerCode']) {
                        $codes[$index]['Viewed'] = $activity['Viewed'];
                    }
                }

                return $codes;
            },
            $viewerCodes,
        );

        $viewerCodeActivityRepoProphecy = $this->prophesize(ViewerCodeActivityInterface::class);
        $viewerCodeActivityRepoProphecy
            ->getStatusesForViewerCodes($viewerCodes)
            ->shouldBeCalled()
            ->willReturn($mergedFixtures);

        $userActorLpaRepoProphecy = $this->prophesize(UserLpaActorMapInterface::class);
        $userActorLpaRepoProphecy
            ->get('3f0455d4-611f-11ed-9b6a-0242ac120002')
            ->shouldBeCalled()
            ->willReturn(
                [
                    'Id'        => 'id',
                    'ActorId'   => '12',
                    'UserId'    => 'user_id',
                    'SiriusUid' => '700000000047',
                ]
            );

        $userActorLpaRepoProphecy
            ->get('19d2d742-437e-438f-8f15-e43e658dcd5b')
            ->shouldBeCalled()
            ->willReturn(null);

        $paperVerificationCodesProphecy = $this->prophesize(PaperVerificationCodesInterface::class);
        $loggerProphecy                 = $this->prophesize(LoggerInterface::class);

        $service = new ViewerCodeService(
            $viewerCodeRepoProphecy->reveal(),
            $viewerCodeActivityRepoProphecy->reveal(),
            $userActorLpaRepoProphecy->reveal(),
            $paperVerificationCodesProphecy->reveal(),
            $loggerProphecy->reveal(),
            $this->createStub(ClockInterface::class),
        );

        $codes = $service->getCodes('3f0455d4-611f-11ed-9b6a-0242ac120002', 'user_id');

        $this->assertEquals('abcdefghijkl', $codes[0]['ViewerCode']);
        $this->assertEquals(12, $codes[0]['ActorId']);
        $this->assertIsArray($codes[0]['Viewed']);
        $this->assertEquals('700000000047', $codes[0]['SiriusUid']);

        $this->assertEquals('123456789101', $codes[1]['ViewerCode']);

        $this->assertArrayHasKey('ActorId', $codes[1]);
        $this->assertFalse($codes[1]['Viewed']);
        $this->assertEquals('700000000047', $codes[0]['SiriusUid']);

        $this->assertArrayHasKey('CreatedBy', $codes[2]);
        $this->assertArrayHasKey('ActorId', $codes[2]);
        $this->assertEquals($codes[2]['CreatedBy'], $codes[2]['ActorId']);
        $this->assertEquals('700000000047', $codes[0]['SiriusUid']);

        $this->assertEquals('asdfghjklzxc', $codes[3]['ViewerCode']);
        $this->assertArrayNotHasKey('ActorId', $codes[3]);
        $this->assertFalse($codes[3]['Viewed']);
        $this->assertEquals('700000000047', $codes[0]['SiriusUid']);
    }

    #[Test]
    public function it_wont_get_codes_if_user_does_not_match(): void
    {
        $viewerCodeRepoProphecy         = $this->prophesize(ViewerCodesInterface::class);
        $viewerCodeActivityRepoProphecy = $this->prophesize(ViewerCodeActivityInterface::class);

        $userActorLpaRepoProphecy = $this->prophesize(UserLpaActorMapInterface::class);
        $userActorLpaRepoProphecy
            ->get('user_actor_lpa_token')
            ->shouldBeCalled()
            ->willReturn(
                [
                    'Id'        => 'id',
                    'UserId'    => 'another_user_id',
                    'SiriusUid' => '700000000047',
                ]
            );

        $paperVerificationCodesProphecy = $this->prophesize(PaperVerificationCodesInterface::class);
        $loggerProphecy                 = $this->prophesize(LoggerInterface::class);

        $service = new ViewerCodeService(
            $viewerCodeRepoProphecy->reveal(),
            $viewerCodeActivityRepoProphecy->reveal(),
            $userActorLpaRepoProphecy->reveal(),
            $paperVerificationCodesProphecy->reveal(),
            $loggerProphecy->reveal(),
            $this->createStub(ClockInterface::class),
        );

        $codes = $service->getCodes('user_actor_lpa_token', 'user_id');

        $this->assertNull($codes);
    }

    #[Test]
    public function it_can_cancel_a_code(): void
    {
        $viewerCodeRepoProphecy = $this->prophesize(ViewerCodesInterface::class);
        $viewerCodeRepoProphecy
            ->get('123412341234')
            ->shouldBeCalled()
            ->willReturn(['UserLpaActor' => 'user_actor_lpa_token']);
        $viewerCodeRepoProphecy
            ->cancel('123412341234', Argument::type(DateTime::class))
            ->shouldBeCalled();

        $viewerCodeActivityRepoProphecy = $this->prophesize(ViewerCodeActivityInterface::class);

        $userActorLpaRepoProphecy = $this->prophesize(UserLpaActorMapInterface::class);
        $userActorLpaRepoProphecy
            ->get('user_actor_lpa_token')
            ->shouldBeCalled()
            ->willReturn(
                [
                    'Id'        => 'id',
                    'UserId'    => 'user_id',
                    'SiriusUid' => '700000000047',
                ]
            );

        $paperVerificationCodesProphecy = $this->prophesize(PaperVerificationCodesInterface::class);
        $loggerProphecy                 = $this->prophesize(LoggerInterface::class);

        $service = new ViewerCodeService(
            $viewerCodeRepoProphecy->reveal(),
            $viewerCodeActivityRepoProphecy->reveal(),
            $userActorLpaRepoProphecy->reveal(),
            $paperVerificationCodesProphecy->reveal(),
            $loggerProphecy->reveal(),
            $this->createStub(ClockInterface::class),
        );

        $service->cancelCode('user_actor_lpa_token', 'user_id', '123412341234');
    }

    #[Test]
    public function it_wont_cancel_a_code_if_the_user_does_not_match(): void
    {
        $viewerCodeRepoProphecy = $this->prophesize(ViewerCodesInterface::class);
        $viewerCodeRepoProphecy
            ->cancel('123412341234', Argument::type(DateTime::class))
            ->shouldNotBeCalled();

        $viewerCodeActivityRepoProphecy = $this->prophesize(ViewerCodeActivityInterface::class);

        $userActorLpaRepoProphecy = $this->prophesize(UserLpaActorMapInterface::class);
        $userActorLpaRepoProphecy
            ->get('user_actor_lpa_token')
            ->shouldBeCalled()
            ->willReturn(
                [
                    'Id'        => 'id',
                    'UserId'    => 'another_user_id',
                    'SiriusUid' => '700000000047',
                ]
            );

        $paperVerificationCodesProphecy = $this->prophesize(PaperVerificationCodesInterface::class);
        $loggerProphecy                 = $this->prophesize(LoggerInterface::class);

        $service = new ViewerCodeService(
            $viewerCodeRepoProphecy->reveal(),
            $viewerCodeActivityRepoProphecy->reveal(),
            $userActorLpaRepoProphecy->reveal(),
            $paperVerificationCodesProphecy->reveal(),
            $loggerProphecy->reveal(),
            $this->createStub(ClockInterface::class),
        );

        $service->cancelCode('user_actor_lpa_token', 'user_id', '123412341234');
    }

    #[Test]
    public function it_wont_cancel_a_code_if_it_cant_find_it(): void
    {
        $viewerCodeRepoProphecy = $this->prophesize(ViewerCodesInterface::class);
        $viewerCodeRepoProphecy
            ->get('123412341234')
            ->shouldBeCalled()
            ->willReturn(null);
        $viewerCodeRepoProphecy
            ->cancel('123412341234', Argument::type(DateTime::class))
            ->shouldNotBeCalled();

        $viewerCodeActivityRepoProphecy = $this->prophesize(ViewerCodeActivityInterface::class);

        $userActorLpaRepoProphecy = $this->prophesize(UserLpaActorMapInterface::class);
        $userActorLpaRepoProphecy
            ->get('user_actor_lpa_token')
            ->shouldBeCalled()
            ->willReturn(
                [
                    'Id'        => 'id',
                    'UserId'    => 'user_id',
                    'SiriusUid' => '700000000047',
                ]
            );

        $paperVerificationCodesProphecy = $this->prophesize(PaperVerificationCodesInterface::class);
        $loggerProphecy                 = $this->prophesize(LoggerInterface::class);

        $service = new ViewerCodeService(
            $viewerCodeRepoProphecy->reveal(),
            $viewerCodeActivityRepoProphecy->reveal(),
            $userActorLpaRepoProphecy->reveal(),
            $paperVerificationCodesProphecy->reveal(),
            $loggerProphecy->reveal(),
            $this->createStub(ClockInterface::class),
        );

        $service->cancelCode('user_actor_lpa_token', 'user_id', '123412341234');
    }

    #[Test]
    public function it_should_fetch_lpa_codes_with_statuses_owners_and_active_count(): void
    {
        $lpaUid            = new LpaUid('700000000047');
        $codes             = [
            [
                'ViewerCode'   => 'active-code',
                'UserLpaActor' => 'token-1',
                'Expires'      => '2026-01-16T23:59:59+00:00',
            ],
            [
                'ViewerCode'   => 'expired-code',
                'UserLpaActor' => 'token-1',
                'Expires'      => '2026-01-14T23:59:59+00:00',
            ],
            [
                'ViewerCode'   => 'cancelled-code',
                'UserLpaActor' => '',
                'CreatedBy'    => '9',
                'Expires'      => '2026-01-16T23:59:59+00:00',
                'Cancelled'    => '2026-01-10T12:00:00+00:00',
            ],
            [
                'ViewerCode'   => 'expires-today-code',
                'UserLpaActor' => 'token-1',
                'Expires'      => '2026-01-15T23:59:59+00:00',
            ],
        ];
        $codesWithStatuses = array_map(fn (array $code): array => $code + ['Viewed' => false], $codes);

        $viewerCodes = $this->createMock(ViewerCodesInterface::class);
        $viewerCodes
            ->expects($this->once())
            ->method('getCodesByLpaIdAsync')
            ->with($lpaUid)
            ->willReturn(Create::promiseFor($codes));

        $viewerCodeActivity = $this->createMock(ViewerCodeActivityInterface::class);
        $viewerCodeActivity
            ->expects($this->once())
            ->method('getStatusesForViewerCodesAsync')
            ->with($codes)
            ->willReturn(Create::promiseFor($codesWithStatuses));

        $userLpaActorMap = $this->createMock(UserLpaActorMapInterface::class);
        $userLpaActorMap
            ->expects($this->once())
            ->method('getAsync')
            ->with('token-1')
            ->willReturn(Create::promiseFor(['Id' => 'token-1', 'ActorId' => 1]));

        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-01-15T10:00:00+00:00'));

        $service = new ViewerCodeService(
            $viewerCodes,
            $viewerCodeActivity,
            $userLpaActorMap,
            $this->createStub(PaperVerificationCodesInterface::class),
            $this->createStub(LoggerInterface::class),
            $clock,
        );

        $result = $service->getCodesForLpaAsync($lpaUid)->wait();

        $this->assertSame(
            [
                'viewerCodes'     => [
                    $codesWithStatuses[0] +
            ['ActorId' => 1],
                    $codesWithStatuses[1] +
            ['ActorId' => 1],
                    $codesWithStatuses[2] +
            ['ActorId' => '9'],
                    $codesWithStatuses[3] +
            ['ActorId' => 1],
                ],
                'activeCodeCount' => 2,
            ],
            $result,
        );
    }

    #[Test]
    public function it_should_log_when_a_code_owner_cannot_be_found(): void
    {
        $codes = [
            [
                'ViewerCode'   => 'code',
                'UserLpaActor' => 'missing-token',
                'Expires'      => '2026-01-16T23:59:59+00:00',
                'Viewed'       => false,
            ],
        ];

        $viewerCodes = $this->createStub(ViewerCodesInterface::class);
        $viewerCodes->method('getCodesByLpaIdAsync')->willReturn(Create::promiseFor($codes));

        $viewerCodeActivity = $this->createStub(ViewerCodeActivityInterface::class);
        $viewerCodeActivity->method('getStatusesForViewerCodesAsync')->willReturn(Create::promiseFor($codes));

        $userLpaActorMap = $this->createStub(UserLpaActorMapInterface::class);
        $userLpaActorMap->method('getAsync')->willReturn(Create::promiseFor(null));

        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects($this->once())
            ->method('error')
            ->with($this->anything(), ['token' => 'missing-token']);

        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-01-15T10:00:00+00:00'));

        $service = new ViewerCodeService(
            $viewerCodes,
            $viewerCodeActivity,
            $userLpaActorMap,
            $this->createStub(PaperVerificationCodesInterface::class),
            $logger,
            $clock,
        );

        $result = $service->getCodesForLpaAsync(new LpaUid('700000000047'))->wait();

        $this->assertSame(['viewerCodes' => $codes, 'activeCodeCount' => 1], $result);
    }

    #[Test]
    public function it_should_not_fetch_statuses_when_an_lpa_has_no_codes(): void
    {
        $viewerCodes = $this->createStub(ViewerCodesInterface::class);
        $viewerCodes->method('getCodesByLpaIdAsync')->willReturn(Create::promiseFor([]));

        $viewerCodeActivity = $this->createMock(ViewerCodeActivityInterface::class);
        $viewerCodeActivity->expects($this->never())->method('getStatusesForViewerCodesAsync');

        $service = new ViewerCodeService(
            $viewerCodes,
            $viewerCodeActivity,
            $this->createStub(UserLpaActorMapInterface::class),
            $this->createStub(PaperVerificationCodesInterface::class),
            $this->createStub(LoggerInterface::class),
            $this->createStub(ClockInterface::class),
        );

        $result = $service->getCodesForLpaAsync(new LpaUid('700000000047'))->wait();

        $this->assertSame(['viewerCodes' => [], 'activeCodeCount' => 0], $result);
    }
}
