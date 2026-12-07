<?php

declare(strict_types=1);

namespace App\Service\ViewerCodes;

use App\DataAccess\DynamoDb\UserLpaActorMap;
use App\Service\Log\EventCodes;
use App\DataAccess\Repository\{KeyCollisionException,
    PaperVerificationCodesInterface,
    UserLpaActorMapInterface,
    ViewerCodeActivityInterface,
    ViewerCodesInterface};
use App\Value\LpaUid;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Promise\Utils;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * @psalm-import-type UserLpaActorMap from UserLpaActorMapInterface
 * @psalm-import-type ViewerCode from ViewerCodesInterface
 * @psalm-import-type ViewerCodeActivity from ViewerCodeActivityInterface
 * @psalm-import-type ViewerCodeWithActivity from ViewerCodeActivityInterface
 * @psalm-type LpaViewerCodes = array{
 *     viewerCodes: ViewerCodeWithActivity[],
 *     activeCodeCount: int,
 * }
 */
class ViewerCodeService
{
    public function __construct(
        private ViewerCodesInterface $viewerCodesRepository,
        private ViewerCodeActivityInterface $viewerCodeActivityRepository,
        private UserLpaActorMapInterface $userLpaActorMapRepository,
        private PaperVerificationCodesInterface $paperVerificationCodesRepository,
        private LoggerInterface $logger,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param string $token
     * @param string $userId
     * @param string $organisation
     * @return null|array {
     *     code: string,
     *     expires: string,
     *     organisation: string,
     *     pvc_expiry?: string
     * }
     */
    public function addCode(string $token, string $userId, string $organisation): ?array
    {
        $map = $this->userLpaActorMapRepository->get($token);

        // Ensure the passed userId matches the passed token
        if ($userId !== $map['UserId']) {
            return null;
        }

        $lpaUid  = new LpaUid($map['SiriusUid'] ?? $map['LpaUid']);
        $expires = new DateTime(
            '23:59:59 +50 days',              // Set to the last moment of the day, x days from now.
            new DateTimeZone('Europe/London') // Ensures we compensate for GMT vs BST.
        );

        do {
            $added = false;

            $code = CodeGenerator::generateCode();

            try {
                $this->viewerCodesRepository->add(
                    $code,
                    $map['Id'],
                    $lpaUid,
                    $expires,
                    $organisation,
                    (string)$map['ActorId']
                );

                $added = true;
            } catch (KeyCollisionException) {
                // Allows the loop to repeat with a new code.
            }
        } while (!$added);

        $response = [
            'code'         => $code,
            'expires'      => $expires->format(DateTimeInterface::ATOM),
            'organisation' => $organisation,
        ];

        if (isset($map['HasPaperVerificationCode']) && $map['HasPaperVerificationCode']) {
            $pvcExpiry = $this->paperVerificationCodesRepository->transitionToDigital(
                $lpaUid,
                (string)$map['ActorId']
            );

            $response['pvc_expiry'] = $pvcExpiry->getData()->expiresAt->format(DateTimeInterface::ATOM);

            $this->userLpaActorMapRepository->removePaperVerificationCodeTag($map['Id']);

            $this->logger->notice(
                'Actor with ID {actor} migrated their LPA with ID {lpaUid} to online',
                [
                    'actorUid'   => $userId,
                    'lpaUid'     => (string)$map['ActorId'],
                    'event_code' => EventCodes::PAPER_VERIFICATION_CODE_PAPER_TO_DIGITAL_TRANSITION,
                ]
            );
        }

        return $response;
    }

    /**
     * @param string $token
     * @param string $userId
     * @return array|null
     * @psalm-return ViewerCodeWithActivity[]|null
     */
    public function getCodes(string $token, string $userId): ?array
    {
        $map = $this->userLpaActorMapRepository->get($token);

        // Ensure the passed userId matches the passed token
        if ($userId !== $map['UserId']) {
            return null;
        }

        $uid   = new LpaUid($map['SiriusUid'] ?? $map['LpaUid']);
        $codes = $this->viewerCodesRepository->getCodesByLpaId($uid);

        if (!empty($codes)) {
            $codes = $this->populateCodeStatuses($codes);
        }

        return $codes;
    }

    /**
     * Cancels an access code initiated by the actor
     *
     * @param string $userLpaActorToken
     * @param string $userId
     * @param string $code
     */
    public function cancelCode(string $userLpaActorToken, string $userId, string $code): void
    {
        $map = $this->userLpaActorMapRepository->get($userLpaActorToken);

        // Ensure the passed userId matches the passed token
        if (empty($map['UserId']) || $userId !== $map['UserId']) {
            return;
        }

        $viewerCode = $this->viewerCodesRepository->get($code);
        if ($viewerCode === null || $viewerCode['UserLpaActor'] !== $userLpaActorToken) {
            return;
        }

        $this->viewerCodesRepository->cancel(
            $code,
            new DateTime()
        );
    }

    /**
     * Gets the viewer codes, with their statuses and creators, for an LPA along with a count of those that
     * are active. The status and creator lookups for the codes are made concurrently.
     *
     * Unlike {@see ViewerCodeService::getCodes()} no ownership check is made, so callers must have already
     * established that the user has access to the LPA.
     *
     * @param LpaUid $lpaUid
     * @return PromiseInterface Fulfilled with LpaViewerCodes
     */
    public function getCodesForLpaAsync(LpaUid $lpaUid): PromiseInterface
    {
        return $this->viewerCodesRepository
            ->getCodesByLpaIdAsync($lpaUid)
            ->then(
                fn (array $codes): array|PromiseInterface => $codes === []
                    ? []
                    : $this->populateCodeStatusesAsync($codes),
            )
            ->then(
                fn (array $codes): array => [
                    'viewerCodes'     => $codes,
                    'activeCodeCount' => $this->countActiveCodes($codes),
                ],
            );
    }

    private function populateCodeStatuses(array $codes): array
    {
        return $this->assignCodeOwners(
            $this->viewerCodeActivityRepository->getStatusesForViewerCodes($codes),
            $this->getCodeOwner(...),
        );
    }

    private function populateCodeStatusesAsync(array $codes): PromiseInterface
    {
        $owners = [];
        foreach (array_unique(array_filter(array_column($codes, 'UserLpaActor'))) as $userLpaActor) {
            $owners[$userLpaActor] = $this->userLpaActorMapRepository
                ->getAsync($userLpaActor)
                ->then(fn (?array $codeOwner): ?array => $this->logMissingCodeOwner($userLpaActor, $codeOwner));
        }

        return Utils::all([
            $this->viewerCodeActivityRepository->getStatusesForViewerCodesAsync($codes),
            Utils::all($owners),
        ])->then(
            fn (array $results): array => $this->assignCodeOwners(
                $results[0],
                fn (string $userLpaActor): ?array => $results[1][$userLpaActor] ?? null,
            ),
        );
    }

    /**
     * Get the actor id for the respective viewer code from either CreatedBy or using UserLpaActor
     * A viewer record will have either UserLpaActor data or CreatedBy data.
     * Around 49 viewer code records missing both and will not be able to show the code creator name on UI
     *
     * @param array $viewerCodesAndStatuses
     * @param callable(string): ?array $codeOwner Fetches the UserLpaActorMap that created a code
     * @return array
     */
    private function assignCodeOwners(array $viewerCodesAndStatuses, callable $codeOwner): array
    {
        foreach ($viewerCodesAndStatuses as $key => $viewerCode) {
            if (empty($viewerCode['UserLpaActor'])) {
                if (!empty($viewerCode['CreatedBy'])) {
                    $viewerCodesAndStatuses[$key]['ActorId'] = $viewerCode['CreatedBy'];
                }
            } else {
                $owner = $codeOwner($viewerCode['UserLpaActor']);
                if ($owner !== null) {
                    $viewerCodesAndStatuses[$key]['ActorId'] = $owner['ActorId'];
                }
            }
        }

        return $viewerCodesAndStatuses;
    }

    /**
     * Codes that have not been cancelled and expire at the end of today or later
     */
    private function countActiveCodes(array $codes): int
    {
        $endOfToday = $this->clock->now()->setTime(23, 59, 59);

        return count(
            array_filter(
                $codes,
                fn (array $code): bool => !array_key_exists('Cancelled', $code)
                    && new DateTimeImmutable($code['Expires']) >= $endOfToday,
            ),
        );
    }

    /**
     * @param string $userLpaActor
     * @return array|null
     * @psalm-return ?UserLpaActorMap
     */
    private function getCodeOwner(string $userLpaActor): ?array
    {
        return $this->logMissingCodeOwner($userLpaActor, $this->userLpaActorMapRepository->get($userLpaActor));
    }

    /**
     * @psalm-param ?UserLpaActorMap $codeOwner
     * @psalm-return ?UserLpaActorMap
     */
    private function logMissingCodeOwner(string $userLpaActor, ?array $codeOwner): ?array
    {
        if ($codeOwner === null) {
            $this->logger->error(
                'Code owner was not fetched for LPA with UserActorLpaToken {token}',
                [
                    'token' => $userLpaActor,
                ]
            );
        }

        return $codeOwner;
    }
}
