<?php

declare(strict_types=1);

namespace Actor\Form\RequestActivationKey;

use Common\Form\AbstractForm;
use Laminas\InputFilter\InputFilterProviderInterface;
use Laminas\Validator\NotEmpty;
use Mezzio\Csrf\CsrfGuardInterface;

class ActorRole extends AbstractForm implements InputFilterProviderInterface
{
    public const string FORM_NAME = 'actor_role';

    public function __construct(CsrfGuardInterface $csrfGuard)
    {
        parent::__construct(self::FORM_NAME, $csrfGuard);

        $this->add(
            [
                'name'    => 'actor_role_radio',
                'type'    => 'Radio',
                'options' => [
                    'value_options' => [
                        'Donor'               => 'Donor',
                        'Attorney'            => 'Attorney',
                        'ReplacementAttorney' => 'ReplacementAttorney',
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
        return [
            'actor_role_radio' => [
                'required'   => true,
                'validators' => [
                    [
                        'name'    => NotEmpty::class,
                        'options' => [
                            'messages' => [
                                NotEmpty::IS_EMPTY => 'request-activation-key.actor-role.field-actor-role.error-empty',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
