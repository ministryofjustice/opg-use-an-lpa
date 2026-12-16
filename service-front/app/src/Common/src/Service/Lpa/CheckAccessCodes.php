<?php

declare(strict_types=1);

namespace Common\Service\Lpa;

use ArrayObject;
use Common\Entity\CombinedLpa;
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

    public function __invoke(string $actorLpaToken, Lpa|CombinedLpa $lpa): ?ArrayObject
    {
        return $this->viewerCodeService->getShareCodes($actorLpaToken, false);
    }
}
