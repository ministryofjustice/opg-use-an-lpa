<?php

declare(strict_types=1);

namespace App\Service\Lpa;

use App\DataAccess\Cache\SessionLpaCacheInterface;
use App\Enum\LpaSource;
use App\Exception\ApiException;
use App\Exception\MissingCodeExpiryException;
use App\Exception\NotFoundException;
use App\Service\Lpa\Combined\FilterActiveActors;
use App\Service\Lpa\Combined\RejectInvalidLpa;
use App\Service\Lpa\Combined\UserLpaActorToken as UserLpaActorTokenResponse;
use App\Service\Lpa\IsValid\IsValidInterface;
use App\Service\Lpa\ResolveActor\HasActorInterface;
use DateTimeImmutable;
use App\DataAccess\Repository\{InstructionsAndPreferencesImagesInterface,
    LpasInterface,
    Response\Lpa,
    Response\LpaInterface,
    UserLpaActorMapInterface,
    ViewerCodeActivityInterface,
    ViewerCodesInterface};
use App\Exception\GoneException;
use App\Service\Equals;
use App\Service\ViewerCodes\ViewerCodeService;
use App\Value\LpaUid;
use DateTime;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Promise\Utils;
use Psr\Log\LoggerInterface;

class SiriusLpaManager implements LpaManagerInterface
{
    public function __construct(
        private UserLpaActorMapInterface $userLpaActorMapRepository,
        private LpasInterface $lpaRepository,
        private ViewerCodesInterface $viewerCodesRepository,
        private ViewerCodeActivityInterface $viewerCodeActivityRepository,
        private InstructionsAndPreferencesImagesInterface $iapRepository,
        private ResolveActor $resolveActor,
        private IsValidLpa $isValidLpa,
        private FilterActiveActors $filterActiveActors,
        private RejectInvalidLpa $rejectInvalidLpa,
        private LoggerInterface $logger,
        private readonly SessionLpaCacheInterface $sessionLpaCache,
        private readonly ViewerCodeService $viewerCodeService,
    ) {
    }

    public function getByUid(LpaUid $uid, ?string $originatorId = null): ?LpaInterface
    {
        $lpa = $this->lpaRepository->get($uid->getLpaUid());
        if ($lpa === null) {
            return null;
        }

        $lpaData = ($this->filterActiveActors)($lpa->getData());

        return new Lpa(
            $lpaData,
            $lpa->getLookupTime(),
        );
    }

    public function getByUserLpaActorToken(string $token, string $userId): ?UserLpaActorTokenResponse
    {
        $lpaActorMap = $this->userLpaActorMapRepository->get($token);

        // Ensure the passed userId matches the passed token
        if ($userId !== $lpaActorMap['UserId']) {
            throw new NotFoundException();
        }

        $lpa = $this->getByUid(new LpaUid($lpaActorMap['SiriusUid']));

        if ($lpa === null) {
            throw new NotFoundException();
        }

        $lpaData = $lpa->getData();

        $result = new UserLpaActorTokenResponse(
            $lpaActorMap['Id'],
            $lpa->getLookupTime(),
            $lpaData
        );

        if (isset($lpaActorMap['DueBy'])) {
            $result = $result->withActivationKeyDueDate(new DateTimeImmutable($lpaActorMap['DueBy']));
        }

        // If an actor has been stored against an LPA then attempt to resolve it from the API return
        if (
            isset($lpaActorMap['ActorId'])
            && ($actor = ($this->resolveActor)($lpaData, (string) $lpaActorMap['ActorId'])) !== null
        ) {
            $result = $result->withActor($actor);
        }

        // Extract and return only LPA's where status is Registered or Cancelled
        if (($this->isValidLpa)($lpaData)) {
            return $result;
        }

        // LPA was found but is not valid for use.
        return null;
    }

    public function getAllActiveForUser(
        string $userId,
        ?string $sessionId = null,
        bool $withViewerCodes = false,
    ): array {
        // Returns an array of all the LPAs Ids (plus other metadata) in the user's account.
        $lpaActorMaps = $this->userLpaActorMapRepository->getByUserId($userId);

        $lpaActorMaps = array_filter($lpaActorMaps, function ($item) {
            return !array_key_exists('ActivateBy', $item);
        });

        return $this->lookupAndFormatLpas($lpaActorMaps, $sessionId, $withViewerCodes);
    }

    public function getAllForUser(string $userId): array
    {
        // Returns an array of all the LPAs Ids (plus other metadata) in the user's account.
        $lpaActorMaps = $this->userLpaActorMapRepository->getByUserId($userId);

        return $this->lookupAndFormatLpas($lpaActorMaps);
    }

    public function getByViewerCode(string $viewerCode, string $donorSurname, ?string $organisation = null): array
    {
        $viewerCodeData = $this->viewerCodesRepository->get($viewerCode);

        if (is_null($viewerCodeData)) {
            $this->logger->info('The code entered by user to view LPA is not found in the database.');
            throw new NotFoundException();
        }

        $lpa = $this->getByUid(new LpaUid($viewerCodeData['SiriusUid']));

        if ($lpa === null) {
            throw new NotFoundException();
        }

        // Whilst the checks in this invokable could be done before we look up the LPA, they are done
        // at this point as we only want to acknowledge if a code has expired if the donor surname matched.
        try {
            ($this->rejectInvalidLpa)($lpa, $viewerCode, $donorSurname, $viewerCodeData);
        } catch (MissingCodeExpiryException) {
            throw ApiException::create('Missing code expiry data in Dynamo response');
        }

        $lpaData = $lpa->getData();

        $result = [
            'date'         => $lpa->getLookupTime()->format('c'),
            'expires'      => $viewerCodeData['Expires']->format('c'),
            'organisation' => $viewerCodeData['Organisation'],
            'lpa'          => $lpaData,
        ];

        if (
            ($lpaData->hasGuidance() ?? false) || ($lpaData->hasRestrictions() ?? false)
        ) {
            $this->logger->info('The LPA has instructions and/or preferences. Fetching images');
            $result['iap'] = $this->iapRepository->getInstructionsAndPreferencesImages((int) $lpaData->getUid());
        }

        if (!is_null($organisation)) {
            // Record the lookup in the activity table
            // We only do this if the organisation is provided
            $this->viewerCodeActivityRepository->recordSuccessfulLookupActivity(
                $viewerCodeData['ViewerCode'],
                $organisation
            );
        }

        return $result;
    }

    /**
     * @param $lpaActorMaps array Map of LPAs from Dynamo
     * @return array an array with formatted LPA results
     */
    private function lookupAndFormatLpas(
        array $lpaActorMaps,
        ?string $sessionId = null,
        bool $withViewerCodes = false,
    ): array {
        $lpaUids = array_column($lpaActorMaps, 'SiriusUid');

        if (empty($lpaUids)) {
            return [];
        }

        // Viewer codes are fetched as each LPA arrives, once per LPA uid
        $viewerCodes = [];
        $onLpa       = $withViewerCodes ? $this->viewerCodeFetcher($viewerCodes) : null;

        // Return all the LPA details based on the Sirius Ids.
        $lpas = $this->sessionLpaCache
            ->lookupAsync(
                $lpaUids,
                $sessionId,
                $this->lpaRepository->lookupAsync(...),
                $onLpa,
            )
            ->wait();

        $viewerCodes = Utils::all($viewerCodes)->wait();

        $result = [];

        // Map the results...
        foreach ($lpaActorMaps as $item) {
            /**
             * Handle the case where the DB contains modernise records but we're running
             * with the combined flag off.
             * @var LpaInterface<IsValidInterface&HasActorInterface>|null $lpa
             */
            $lpa = $lpas[$item['SiriusUid'] ?? 'ERROR'] ?? null;

            if ($lpa === null) {
                continue;
            }

            $lpaData = $lpa->getData();
            $actor   = ($this->resolveActor)($lpaData, (string) $item['ActorId']);

            $added = $item['Added']->format('Y-m-d H:i:s');

            //Extract and return only LPA's where status is Registered or Cancelled
            if (($this->isValidLpa)($lpaData)) {
                $result[$item['Id']] = [
                    'user-lpa-actor-token' => $item['Id'],
                    'date'                 => $lpa->getLookupTime()->format('c'),
                    'actor'                => $actor,
                    'lpa'                  => $lpaData,
                    'added'                => $added,
                ];

                if ($withViewerCodes) {
                    $result[$item['Id']] += $viewerCodes[$item['SiriusUid']];
                }
            }
        }

        return $result;
    }

    /**
     * Creates an LPA lookup callback that starts fetching the viewer codes of each valid LPA, once per LPA uid.
     *
     * @param array<array-key, PromiseInterface> $viewerCodes Populated with the viewer code promises, keyed by LPA uid
     * @psalm-param-out array<array-key, PromiseInterface> $viewerCodes
     */
    private function viewerCodeFetcher(array &$viewerCodes): callable
    {
        return function (LpaInterface $lpa, string $uid) use (&$viewerCodes): ?PromiseInterface {
            /** @var IsValidInterface $lpaData */
            $lpaData = $lpa->getData();

            if (!($this->isValidLpa)($lpaData)) {
                return null;
            }

            return $viewerCodes[$uid] ??= $this->viewerCodeService->getCodesForLpaAsync(new LpaUid($uid));
        };
    }
}
