<?php

declare(strict_types=1);

namespace Common\Validator;

use DateTime;

class DobValidator extends DateValidator
{
    public const AGE_NEGATIVE  = 'ageNegative';
    public const AGE_TOO_YOUNG = 'ageTooYoung';

    /**
     * @var string[]
     */
    protected array $messageTemplates = [
        //  From parent
        self::DATE_INVALID_FORMAT => 'Date of birth value must be provided in an array',
        self::DATE_EMPTY          => 'common.field-dob.error-empty',
        self::DATE_INVALID        => 'common.field-dob.error-invalid',
        self::DAY_INCOMPLETE      => 'common.field-dob.error-missing-day',
        self::MONTH_INCOMPLETE    => 'common.field-dob.error-missing-month',
        self::YEAR_INCOMPLETE     => 'common.field-dob.error-missing-year',
        self::AGE_NEGATIVE        => 'common.field-dob.error-in-future',
        self::AGE_TOO_YOUNG       => 'common.field-dob.error-too-young',
    ];

    /**
     * @param mixed $value
     * @return bool
     * @throws \Exception
     */
    public function isValid($value)
    {
        $valid = parent::isValid($value);

        if ($valid) {
            //  This can't fail if the parent validation has run successfully
            $date = $this->parseDateArray($value['day'], $value['month'], $value['year']);
            $now  = new DateTime();

            if ($date > $now) {
                $this->error(self::AGE_NEGATIVE);

                $valid = false;
            } else {
                //  Validate the age is 18
                $then = $now->modify('-18 years');

                if ($date > $then) {
                    $this->error(self::AGE_TOO_YOUNG);

                    $valid = false;
                }
            }
        }

        return $valid;
    }
}
