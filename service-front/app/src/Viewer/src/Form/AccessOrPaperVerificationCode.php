<?php

declare(strict_types=1);

namespace Viewer\Form;

use Common\Filter\ConvertQuotesToApostrophe;
use Common\Filter\AccessOrPaperVerificationCodeFilter;
use Common\Form\AbstractForm;
use Laminas\Filter\StringTrim;
use Laminas\InputFilter\InputFilterProviderInterface;
use Laminas\Validator\NotEmpty;
use Laminas\Validator\Regex;
use Mezzio\Csrf\CsrfGuardInterface;

class AccessOrPaperVerificationCode extends AbstractForm implements InputFilterProviderInterface
{
    public const FORM_NAME = 'access_or_paper_verification_code';

    public function __construct(CsrfGuardInterface $csrfGuard)
    {
        parent::__construct(self::FORM_NAME, $csrfGuard);

        $this->add([
            'name' => 'lpa_code',
            'type' => 'Text',
        ]);

        $this->add([
            'name' => 'donor_surname',
            'type' => 'Text',
        ]);
    }

    public function getInputFilterSpecification(): array
    {
        return [
            'lpa_code'      => [
                'required'   => true,
                'filters'    => [
                    ['name' => StringTrim::class],
                    ['name' => AccessOrPaperVerificationCodeFilter::class],
                ],
                'validators' => [
                    [
                        'name'                   => NotEmpty::class,
                        'break_chain_on_failure' => true,
                        'options'                => [
                            'message' => 'view-lpa.enter-code-paper-verification.field-lpa-code.error-invalid-format',
                        ],
                    ],
                    [
                        'name'                   => Regex::class,
                        'break_chain_on_failure' => true,
                        'options'                => [
                            'pattern' => '/^([A-Z0-9]{12}|P(-[A-Z0-9]{4}){3}-[A-Z0-9]{2})$/',
                            'message' => 'view-lpa.enter-code-paper-verification.field-lpa-code.error-invalid-format',
                        ],
                    ],
                ],
            ],
            'donor_surname' => [
                'required'   => true,
                'filters'    => [
                    ['name' => StringTrim::class],
                    ['name' => ConvertQuotesToApostrophe::class],
                ],
                'validators' => [
                    [
                        'name'                   => NotEmpty::class,
                        'break_chain_on_failure' => true,
                        'options'                => [
                            'message' => 'view-lpa.enter-code-paper-verification.field-donor-surname.error-empty',
                        ],
                    ],
                ],
            ],
        ];
    }
}
