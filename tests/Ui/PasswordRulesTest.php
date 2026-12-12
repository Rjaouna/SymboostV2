<?php

namespace App\Tests\Ui;

use App\Entity\User;
use App\Form\{ChangePasswordFormType, ProfilePasswordFormType};
use App\Security\PasswordPolicy;
use App\Validator\{NotCompromisedPassword, NotCompromisedPasswordValidator};
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpClient\{MockHttpClient, Response\MockResponse};
use Symfony\Component\Validator\Constraints\NotCompromisedPasswordValidator as SymfonyPasswordValidator;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class PasswordRulesTest extends KernelTestCase
{
    private function validator(string $response = ''): ValidatorInterface
    {
        self::bootKernel();
        $client = new MockHttpClient(static fn () => new MockResponse($response));
        static::getContainer()->set(NotCompromisedPasswordValidator::class, new NotCompromisedPasswordValidator(
            new SymfonyPasswordValidator($client, 'UTF-8', true), new NullLogger(),
        ));

        return static::getContainer()->get(ValidatorInterface::class);
    }

    private function constraints(string $type, array $options = []): array
    {
        return static::getContainer()->get(FormFactoryInterface::class)->create($type, null, $options)
            ->get('plainPassword')->get('first')->getConfig()->getOption('constraints');
    }

    public static function forms(): array
    {
        return [[ChangePasswordFormType::class], [ProfilePasswordFormType::class]];
    }

    /** @dataProvider forms */
    public function testCustomerPasswordsDoNotRequireSymbolsOrLetterCase(string $type): void
    {
        $validator = $this->validator();
        $constraints = $this->constraints($type, ['require_strong_password' => false]);
        foreach (['Rido26', 'abc123', 'ABC123', 'Ridouane2026', 'ridouane2026a', 'RIDOUANE2026A'] as $password) {
            self::assertCount(0, $validator->validate($password, $constraints));
        }
        foreach (['', 'short', str_repeat('a', 4097)] as $password) {
            self::assertGreaterThan(0, count($validator->validate($password, $constraints)));
        }
    }

    /** @dataProvider forms */
    public function testTheDefaultPolicyStillRejectsPredictablePasswords(string $type): void
    {
        $validator = $this->validator();
        self::assertGreaterThan(0, count($validator->validate('Ridouane2026', $this->constraints($type))));
        $violations = $validator->validate('A9!bC2@dE3#', $this->constraints($type));
        self::assertContains(\Symfony\Component\Validator\Constraints\Length::TOO_SHORT_ERROR, array_map(static fn ($error) => $error->getCode(), iterator_to_array($violations)));
    }

    /** @dataProvider forms */
    public function testSimplerPasswordsAreStillRejectedWhenCompromised(string $type): void
    {
        $password = 'Ridouane2026';
        $validator = $this->validator(substr(strtoupper(sha1($password)), 5).":123\r\n");
        $violations = $validator->validate($password, $this->constraints($type, ['require_strong_password' => false]));
        self::assertCount(1, $violations);
        self::assertSame(NotCompromisedPassword::COMPROMISED_PASSWORD_ERROR, $violations[0]->getCode());
    }

    public static function accounts(): array
    {
        return [
            ['Revendeur', ['ROLE_USER'], false],
            ['Revendeur', ['ROLE_ADMIN'], true],
            ['Revendeur', ['ROLE_SUPER_ADMIN'], true],
            ['Revendeur', ['ROLE_COMMERCIAL'], true],
            ['Administrateur', ['ROLE_ADMIN'], true],
            ['Commercial', ['ROLE_COMMERCIAL'], true],
            [null, ['ROLE_USER'], true],
        ];
    }

    /** @dataProvider accounts */
    public function testPrivilegedAndUnknownAccountsKeepTheStrongerPolicy(?string $type, array $roles, bool $expected): void
    {
        $user = (new User())->setRoles($roles);
        if ($type !== null) $user->setType($type);
        self::assertSame($expected, PasswordPolicy::requiresStrength($user));
    }
}
