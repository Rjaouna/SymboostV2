<?php

namespace App\Tests\Security;

use App\Security\PasswordPolicy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\{Length, Regex};
use Symfony\Component\Validator\Validation;

final class PasswordPolicyTest extends TestCase
{
    public function testSixCharactersWithLettersAndDigits(): void
    {
        $validator = Validation::createValidator();
        $rules = [new Length(min: PasswordPolicy::SIMPLE_MIN_LENGTH, max: 4096), new Regex(pattern: PasswordPolicy::SIMPLE_PATTERN)];
        foreach (['abc123', 'ABC123', 'a12345', 'Abc12!', 'Abc123-xyz!', 'asma@gmail.com'] as $password) {
            self::assertCount(0, $validator->validate($password, $rules));
        }
        foreach (['abc12', 'abcdef', '123456'] as $password) {
            self::assertGreaterThan(0, count($validator->validate($password, $rules)));
        }
    }
}
