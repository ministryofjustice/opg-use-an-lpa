<?php

declare(strict_types=1);

namespace Actor\Form\RequestActivationKey;

use Common\Filter\{LpaUidFormat, StripSpacesAndHyphens};
use Common\Form\AbstractForm;
use Common\Validator\{DammCheck, LuhnCheck, MerisReferenceCheckValidator, SiriusReferenceStartsWithCheck};
use Laminas\Filter\StringTrim;
use Laminas\InputFilter\InputFilterProviderInterface;
use Laminas\Validator\{Digits, NotEmpty, StringLength, Regex};
use Mezzio\Csrf\CsrfGuardInterface;

class RequestReferenceNumber extends AbstractForm implements InputFilterProviderInterface
{
    public const string FORM_NAME = 'request_activation_key_reference_number';

    public function __construct(
        CsrfGuardInterface $csrfGuard,
        private bool $merisEntryEnabled,
        private bool $paperVerification,
    ) {
        parent::__construct(self::FORM_NAME, $csrfGuard);

        $this->add([
            'name' => 'opg_reference_number',
            'type' => 'Text',
        ]);
    }

    /**
     * @return array
     * @codeCoverageIgnore
     */
    public function getInputFilterSpecification(): array
    {
        $validators          = [
            [
                'name'                   => NotEmpty::class,
                'break_chain_on_failure' => true,
                'options'                => [
                    'message' => 'request-activation-key.reference-number.field-lpa-reference-number.error-empty',
                ],
            ],
            [
                'name'                   => Digits::class,
                'break_chain_on_failure' => true,
                'options'                => [
                    'message'
                        => 'request-activation-key.reference-number.field-lpa-reference-number.error-not-digits',
                ],
            ],
            [
                'name'                   => SiriusReferenceStartsWithCheck::class,
                'break_chain_on_failure' => true,
            ],
            [
                'name' => LuhnCheck::class,
            ],
        ];
        $stringLength        = [
            'name'                   => StringLength::class,
            'break_chain_on_failure' => true,
            'options'                => [
                'encoding' => 'UTF-8',
                'min'      => 12,
                'max'      => 12,
                'messages' => [
                    StringLength::TOO_LONG  =>
                        'request-activation-key.reference-number.field-lpa-reference-number.error-too-long',
                    StringLength::TOO_SHORT =>
                        'request-activation-key.reference-number.field-lpa-reference-number.error-too-short',
                ],
            ],
        ];
        $merisReferenceCheck = [
            'name' => MerisReferenceCheckValidator::class,
        ];

        if ($this->merisEntryEnabled) {
            array_push($validators, $merisReferenceCheck);
        } else {
            array_push($validators, $stringLength);
        }

        if ($this->paperVerification) {
            $validators = [
                [
                    'name'                   => NotEmpty::class,
                    'break_chain_on_failure' => true,
                    'options'                => [
                        'message' => 'request-activation-key.reference-number.field-lpa-reference-number.error-empty',
                    ],
                ],
                [
                    'name'                   => Regex::class,
                    'break_chain_on_failure' => true,
                    'options'                => [
                        'pattern' => $this->merisEntryEnabled
                            ? '/^(7\d{11}|(M|m)(-\d{4}){3}|(2|3)\d{6})$/'
                            : '/^(7\d{11}|(M|m)(-\d{4}){3})$/i',
                        'message' =>
                            'request-activation-key.reference-number.field-lpa-reference-number.error-invalid-format',
                    ],
                ],
                [
                    'name' => LuhnCheck::class,
                ],
                [
                    'name' => DammCheck::class,
                ],
            ];
        }

        return [
            'opg_reference_number' => [
                'filters'    => [
                    ['name' => StringTrim::class],
                    ['name' => StripSpacesAndHyphens::class],
                    ['name' => LpaUidFormat::class],
                ],
                'validators' => $validators,
            ],
        ];
    }
}
