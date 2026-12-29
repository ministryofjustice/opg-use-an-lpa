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
use Psr\Log\LoggerInterface;

final class CheckAccessCodes
{
    public function __construct(
        private ViewerCodeService $viewerCodeService,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(string $actorLpaToken, Lpa|CombinedLpa $lpa): ArrayObject
    {
        $shareCodes = $this->viewerCodeService->getShareCodes($actorLpaToken, false);

        if ($shareCodes === null) {
            return new ArrayObject();
        }

        foreach ($shareCodes as $key => $code) {
            $shareCodes[$key]                = $this->resolveCodeCreator($lpa, $code);
            $shareCodes[$key]['Cancellable'] = $this->isCancellable($shareCodes[$key], $actorLpaToken);
        }
        return $shareCodes;
    }

    private function resolveCodeCreator(Lpa|CombinedLpa $lpa, array $code): array
    {
        if (!isset($code['ActorId'])) {
            return $code;
        }

        $code = $this->updateCreatedBy(
            $code,
            $lpa->getDonor(),
            $this->getActorName($lpa->getDonor())
        );

        foreach ($lpa->getAttorneys() ?? [] as $attorney) {
            $code = $this->updateCreatedBy(
                $code,
                $attorney,
                $this->getActorName($attorney)
            );
        }

        foreach ($lpa->getTrustCorporations() ?? [] as $trustCorporation) {
            if ($trustCorporation instanceof CaseActor) {
                $companyName = $trustCorporation->getCompanyName();
            } elseif ($trustCorporation instanceof Person) {
                $companyName = $trustCorporation->getCompanyName();
            } else {
                continue;
            }

            $code = $this->updateCreatedBy(
                $code,
                $trustCorporation,
                $companyName
            );
        }

        $this->logger->debug(
            'Created by resolved to {actor_name}',
            [
                'actor_name' => $code['CreatedBy'] ?? 'NULL',
            ]
        );

        return $code;
    }

    private function updateCreatedBy(array $code, CaseActor|Person|null $actor, ?string $createdBy): array
    {
        if ($actor !== null && $this->idMatch($actor, $code)) {
            $code['CreatedBy'] = $createdBy;
        }

        return $code;
    }

    private function getActorName(CaseActor|Person|null $actor): ?string
    {
        if ($actor === null) {
            return null;
        }

        return ($actor->getFirstname() ?? '') . ' ' . ($actor->getSurname() ?? '');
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
