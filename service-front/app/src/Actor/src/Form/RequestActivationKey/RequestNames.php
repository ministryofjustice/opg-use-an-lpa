<?php

declare(strict_types=1);

namespace Actor\Form\RequestActivationKey;

use Common\Filter\ConvertQuotesToApostrophe;
use Common\Form\AbstractForm;
use Laminas\Filter\StringTrim;
use Laminas\InputFilter\InputFilterProviderInterface;
use Laminas\Validator\{NotEmpty};
use Mezzio\Csrf\CsrfGuardInterface;

class RequestNames extends AbstractForm implements InputFilterProviderInterface
{
    public const string FORM_NAME = 'request_activation_key_names';

    public function __construct(CsrfGuardInterface $csrfGuard, private bool $isModernised)
    {
        parent::__construct(self::FORM_NAME, $csrfGuard);

        $this->add([
            'name' => 'first_names',
            'type' => 'Text',
        ]);

        $this->add([
            'name' => 'last_name',
            'type' => 'Text',
        ]);
    }

    /**
     * @return array
     * @codeCoverageIgnore
     */
    public function getInputFilterSpecification(): array
    {
        return [
            'first_names' => [
                'filters'    => [
                    ['name' => StringTrim::class],
                    ['name' => ConvertQuotesToApostrophe::class],
                ],
                'validators' => [
                    [
                        'name'    => NotEmpty::class,
                        'options' => [
                            'message' => $this->isModernised
                                ? 'request-activation-key.your-name.field-first-names.error-empty'
                                : 'request-activation-key.your-name.field-first-names.error-empty-single',
                        ],
                    ],
                ],
            ],
            'last_name'   => [
                'filters'    => [
                    ['name' => StringTrim::class],
                ],
                'validators' => [
                    [
                        'name'    => NotEmpty::class,
                        'options' => [
                            'message' => 'request-activation-key.your-name.field-last-name.error-empty',
                        ],
                    ],
                ],
            ],
        ];
    }
}
