<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraints\NotCompromisedPassword as SymfonyNotCompromisedPassword;

final class NotCompromisedPassword extends SymfonyNotCompromisedPassword
{
    public const CHECK_UNAVAILABLE_ERROR = '445db52f-5fc7-4c43-b13c-b832512b2362';

    protected const ERROR_NAMES = [
        self::CHECK_UNAVAILABLE_ERROR => 'CHECK_UNAVAILABLE_ERROR',
    ] + parent::ERROR_NAMES;

    public string $unavailableMessage = 'La vérification de sécurité du mot de passe est momentanément indisponible. Aucun changement n’a été effectué. Réessayez dans quelques instants.';

    public function validatedBy(): string
    {
        return NotCompromisedPasswordValidator::class;
    }
}
