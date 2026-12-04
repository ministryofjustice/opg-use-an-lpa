<?php

declare(strict_types=1);

namespace Actor\Form\RequestActivationKey;

use Common\Form\AbstractForm;
use Common\Validator\NotEmptyConditional;
use Laminas\Filter\StringToUpper;
use Laminas\Filter\StringTrim;
use Laminas\InputFilter\InputFilterProviderInterface;
use Laminas\Validator\NotEmpty;
use Mezzio\Csrf\CsrfGuardInterface;

class RequestPostcode extends AbstractForm implements InputFilterProviderInterface
{
    public const string FORM_NAME = 'request_activation_key_postcode';

    public function __construct(CsrfGuardInterface $csrfGuard)
    {
        parent::__construct(self::FORM_NAME, $csrfGuard);

        $this->add(
            [
                'name' => 'postcode',
                'type' => 'Text',
            ]
        );

        $this->add(
            [
                'name'    => 'live_in_uk',
                'type'    => 'Radio',
                'options' => [
                    'value_options' => [
                        'Yes' => 'Yes',
                        'No'  => 'No',
                    ],
                ],
            ]
        );
    }

    /**
     * @return array
     * @codeCoverageIgnore
     */
    public function getInputFilterSpecification(): array
    {
        $emptyValidator = [
            'name'    => NotEmpty::class,
            'options' => [
                'message' => 'request-activation-key.postcode.field-postcode.error-empty',
            ],
        ];
        return [
            'live_in_uk' => [
                'required'   => true,
                'validators' => [
                    [
                        'name'                   => NotEmpty::class,
                        'break_chain_on_failure' => true,
                        'options'                => [
                            'messages' => [
                                NotEmpty::IS_EMPTY => 'request-activation-key.postcode.field-live-in-uk.error-empty',
                            ],
                        ],
                    ],
                ],
            ],
            'postcode'   => [
                'filters'    => [
                    ['name' => StringTrim::class],
                    ['name' => StringToUpper::class],
                ],
                'validators' => [
                    [
                        'name'    => NotEmptyConditional::class,
                        'options' => [
                            'message'         => 'request-activation-key.postcode.field-postcode.error-empty',
                            'dependant'       => 'live_in_uk',
                            'dependant_value' => 'No',
                        ],
                    ],
                ],
            ],
        ];
    }
}
