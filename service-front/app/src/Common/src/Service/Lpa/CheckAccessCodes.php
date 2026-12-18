<?php

declare(strict_types=1);

namespace Common\Service\Lpa;

use ArrayObject;
use DateTime;
use Common\Entity\CaseActor;
use Common\Entity\CombinedLpa;
use Common\Entity\Person;
use Common\Service\Lpa\{LpaService, ViewerCodeService};
use Common\Entity\Lpa;
use phpDocumentor\Reflection\Types\Null_;
use Psr\Log\LoggerInterface;

final class CheckAccessCodes
{
    public function __construct(
        private ViewerCodeService $viewerCodeService,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(string $actorLpaToken, Lpa|CombinedLpa $lpa): ?ArrayObject
    {
        $shareCodes = $this->viewerCodeService->getShareCodes($actorLpaToken, false);
        foreach ($shareCodes as $key => $code) {
            $shareCodes[$key]                = $this->resolveCodeCreator($lpa, $shareCodes[$key]);
            $shareCodes[$key]['Cancellable'] = $this->isCancellable($shareCodes[$key], $actorLpaToken);
        }
        return $shareCodes;
    }

    private function resolveCodeCreator(Lpa|CombinedLpa $lpa, array $code): array
    {
        if (!isset($code['ActorId'])) {
            return $code;
        }

        $donor = $lpa->getDonor();

        if ($donor !== null) {
            if ($this->idMatch($donor, $code)) {
                $code['CreatedBy'] = ($donor->getFirstname() ?? '') . ' ' . ($donor->getSurname() ?? '');
            }
        }

        foreach ($lpa->getAttorneys() as $attorney) {
            if ($this->idMatch($attorney, $code)) {
                $code['CreatedBy'] = ($attorney->getFirstname() ?? '') . ' ' . ($attorney->getSurname() ?? '');
            }
        }

        foreach ($lpa->getTrustCorporations() as $trustCorporation) {
            if ($this->idMatch($trustCorporation, $code)) {
                $code['CreatedBy'] = $trustCorporation->getCompanyName();
            }
        }

        return $code;
    }

    private function idMatch(CaseActor|Person $actor, array $code): bool
    {
        return $actor->getId() === $code['ActorId']
        || intval($actor->getUId()) === $code['ActorId'];
    }

    private function isCancellable(array $code, string $actorLpaToken): bool
    {
        if (
            new DateTime($code['Expires']) >= (new DateTime('now'))->setTime(23, 59, 59)
            && !array_key_exists('Cancelled', $code)
            && $actorLpaToken === $code['UserLpaActor']
        ) {
            return true;
        }
        return false;
    }
}
