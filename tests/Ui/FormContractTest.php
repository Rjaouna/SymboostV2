<?php

namespace App\Tests\Ui;

use App\Entity\User;
use App\Form\ProfilePasswordFormType;
use App\Form\UserType;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Form\FormFactoryInterface;

final class FormContractTest extends WebTestCase
{
    public function testRegistrationUsesTheGlobalFloatingFieldComponent(): void
    {
        $client = static::createClient();

        $client->request('GET', '/register');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists(
            'form .form-floating.sb-field-floating input[type="email"] + label',
        );
        self::assertSelectorExists(
            'form input[name="registration_email_form[_token]"][value]:not([value=""])',
        );
        self::assertSelectorExists(
            'form .sb-honeypot[hidden] input[name="registration_email_form[companyWebsite]"]',
        );
        self::assertSelectorExists('form input[name="registration_email_form[humanCheck]"]');
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
    }

    public function testClientCodeIsLockedByDefault(): void
    {
        self::bootKernel();

        $form = static::getContainer()
            ->get(FormFactoryInterface::class)
            ->create(UserType::class, new User());
        $attributes = $form->get('codeClient')->getConfig()->getOption('attr');

        self::assertTrue($attributes['readonly'] ?? false);
        self::assertSame('off', $attributes['autocomplete'] ?? null);
    }

    public function testOfficialCompanyDataCanBeProtectedAsAGroup(): void
    {
        self::bootKernel();

        $form = static::getContainer()
            ->get(FormFactoryInterface::class)
            ->create(UserType::class, new User(), [
                'protect_official_company_data' => true,
            ]);

        foreach ([
            'nomSociete',
            'numeroSiret',
            'siren',
            'formeJuridique',
            'codeApeNaf',
            'numeroTvaIntracommunautaire',
            'adresse',
            'codePostal',
            'ville',
            'pays',
        ] as $field) {
            $attributes = $form->get($field)->getConfig()->getOption('attr');

            self::assertTrue($attributes['readonly'] ?? false, $field);
            self::assertSame('input', $attributes['data-sensitive-section-target'] ?? null, $field);
        }
    }

    public function testProfilePasswordFormRequiresTheCurrentPasswordAndConfirmation(): void
    {
        self::bootKernel();

        $form = static::getContainer()
            ->get(FormFactoryInterface::class)
            ->create(ProfilePasswordFormType::class);

        self::assertTrue($form->has('currentPassword'));
        self::assertTrue($form->has('plainPassword'));
        self::assertSame('Mot de passe actuel', $form->get('currentPassword')->getConfig()->getOption('label'));
        self::assertSame('Confirmer le nouveau mot de passe', $form->get('plainPassword')->get('second')->getConfig()->getOption('label'));
    }
}
