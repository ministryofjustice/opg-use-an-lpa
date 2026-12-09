<?php

declare(strict_types=1);

namespace Actor\Form\AddLpa;

use Common\Filter\ActorViewerCodeFilter;
use Common\Form\AbstractForm;
use Laminas\Filter\StringTrim;
use Laminas\InputFilter\InputFilterProviderInterface;
use Laminas\Validator\NotEmpty;
use Laminas\Validator\Regex;
use Laminas\Validator\StringLength;
use Mezzio\Csrf\CsrfGuardInterface;

class ActivationKey extends AbstractForm implements InputFilterProviderInterface
{
    public const string FORM_NAME = 'lpa_add_activation_key';

    public function __construct(CsrfGuardInterface $csrfGuard)
    {
        parent::__construct(self::FORM_NAME, $csrfGuard);

        $this->add(
            [
                'name' => 'activation_key',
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
            'activation_key' => [
                'filters'    => [
                    ['name' => StringTrim::class],
                    ['name' => ActorViewerCodeFilter::class],
                ],
                'validators' => [
                    [
                        'name'                   => NotEmpty::class,
                        'break_chain_on_failure' => true,
                        'options'                => [
                            'message' => 'add-lpa.activation-key.field-activation-key.error-empty',
                        ],
                    ],
                    [
                        'name'                   => Regex::class,
                        'break_chain_on_failure' => true,
                        'options'                => [
                            'pattern' => '/^(?![Cc][[:alnum:]]{12,}).*$/',
                            'message' => 'add-lpa.activation-key.field-activation-key.error-too-long-with-prefix',
                        ],
                    ],
                    [
                        'name'                   => StringLength::class,
                        'break_chain_on_failure' => true,
                        'options'                => [
                            'encoding' => 'UTF-8',
                            'min'      => 12,
                            'max'      => 12,
                            'messages' => [
                                StringLength::TOO_LONG  => 'add-lpa.activation-key.field-activation-key.error-too-long',
                                StringLength::TOO_SHORT =>
                                    'add-lpa.activation-key.field-activation-key.error-too-short',
                            ],
                        ],
                    ],
                    [
                        'name'                   => Regex::class,
                        'break_chain_on_failure' => true,
                        'options'                => [
                            'pattern' => '/^[[:alnum:]]{12}$/',
                            'message' => 'add-lpa.activation-key.field-activation-key.error-invalid-format',
                        ],
                    ],
                ],
            ],
        ];
    }
}
