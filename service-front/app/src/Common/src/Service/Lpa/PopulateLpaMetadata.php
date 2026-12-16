<?php

declare(strict_types=1);

namespace Common\Service\Lpa;

use ArrayObject;

/**
 * Given a collection of LPAs, as fetched with their viewer codes, will attach metadata to each LPA describing the
 * number of active ViewerCodes and the LPAs active status
 */
class PopulateLpaMetadata
{
    /**
     * @param ArrayObject $lpas A list of LPAs to attach metadata to
     * @return ArrayObject
     */
    public function __invoke(ArrayObject $lpas): ArrayObject
    {
        foreach ($lpas as $lpaKey => $lpaData) {
            $lpas->$lpaKey->activeCodeCount = $lpaData['activeCodeCount'] ?? 0;
            $lpas->$lpaKey->actorActive     =
                $lpaData['actor']['type'] === 'donor' || $lpaData['actor']['details']->getSystemStatus();
        }

        return $lpas;
    }
}
