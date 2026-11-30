<?php

declare(strict_types=1);

namespace CommonTest\Validator;

use Common\Validator\LuhnCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LuhnCheckTest extends TestCase
{
    private LuhnCheck $validator;

    public function setUp(): void
    {
        $this->validator = new LuhnCheck();
    }

    #[DataProvider('validFormatProvider')]
    public function testIsValidReference($reference_number): void
    {
        $isValid = $this->validator->isValid($reference_number);

        $this->assertTrue($isValid);
    }

    public static function validFormatProvider()
    {
        return [
            ['700000000252'],
            ['700000000047'],
            ['700000000138'],
            ['712121234926'],
            ['322271628'],
            ['4417123456789113'],
        ];
    }

    #[DataProvider('notValidFormatProvider')]
    public function testIsValidNotValidFormat($reference_number): void
    {
        $isValid = $this->validator->isValid($reference_number);

        $this->assertEquals([
            LuhnCheck::INVALID_REFERENCE => 'common.field-reference-number.error-invalid',
        ], $this->validator->getMessages());

        $this->assertFalse($isValid);
    }

    public static function notValidFormatProvider()
    {
        return [
            ['700000000132'],
            ['700000000254'],
            ['711111111526'],
        ];
    }
}
