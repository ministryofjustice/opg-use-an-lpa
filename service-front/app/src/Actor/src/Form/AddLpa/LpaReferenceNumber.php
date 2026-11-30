<?php

declare(strict_types=1);

namespace Actor\Form\AddLpa;

use Common\Filter\StripSpacesAndHyphens;
use Common\Form\AbstractForm;
use Common\Validator\DammCheck;
use Common\Validator\LuhnCheck;
use Common\Validator\SiriusReferenceStartsWithCheck;
use Laminas\Filter\StringTrim;
use Laminas\InputFilter\InputFilterProviderInterface;
use Laminas\Validator\NotEmpty;
use Laminas\Validator\Regex;
use Laminas\Validator\StringLength;
use Mezzio\Csrf\CsrfGuardInterface;

class LpaReferenceNumber extends AbstractForm implements InputFilterProviderInterface
{
    public const string FORM_NAME = 'lpa_add_reference_number';

    public function __construct(CsrfGuardInterface $csrfGuard, private bool $paperVerification)
    {
        parent::__construct(self::FORM_NAME, $csrfGuard);

        $this->add(
            [
                'name' => 'reference_number',
                'type' => 'Text',
            ]
        );
    }

    /**
     * @return array
     * @codeCoverageIgnore
     */
    public function getInputFilterSpecification(): array
    {
        return [
            'reference_number' => [
                'filters'    => [
                    ['name' => StringTrim::class],
                    ['name' => StripSpacesAndHyphens::class],
                ],
                'validators' => [
                    [
                        'name'                   => NotEmpty::class,
                        'break_chain_on_failure' => true,
                        'options'                => [
                            'message' => 'add-lpa.lpa-reference-number.field-reference-number.error-empty',
                        ],
                    ],
                    [
                        'name'                   => StringLength::class,
                        'break_chain_on_failure' => true,
                        'options'                => [
                            'encoding' => 'UTF-8',
                            'min'      => 12,
                            'max'      => $this->paperVerification ? 13 : 12,
                            'messages' => [
                                StringLength::TOO_LONG  =>
                                    'add-lpa.lpa-reference-number.field-reference-number.error-too-long',
                                StringLength::TOO_SHORT =>
                                    'add-lpa.lpa-reference-number.field-reference-number.error-too-short',
                            ],
                        ],
                    ],
                    [
                        'name'                   => Regex::class,
                        'break_chain_on_failure' => true,
                        'options'                => [
                            'pattern' => $this->paperVerification ? '/^(M|m)?\d{12}$/' : '/^\d{12}$/',
                            'message' => 'add-lpa.lpa-reference-number.field-reference-number.error-invalid-format',
                        ],
                    ],
                    [
                        'name'                   => SiriusReferenceStartsWithCheck::class,
                        'break_chain_on_failure' => true,
                    ],
                    [
                        'name' => LuhnCheck::class,
                    ],
                    [
                        'name' => DammCheck::class,
                    ],
                ],
            ],
        ];
    }
}
