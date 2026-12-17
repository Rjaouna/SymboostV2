<?php

namespace App\Security;

use App\Entity\User;

final class PasswordPolicy
{
    public const SIMPLE_MIN_LENGTH = 6;
    public const STRONG_MIN_LENGTH = 12;
    public const SIMPLE_HELP = '6 caractères minimum, avec une lettre et un chiffre, ou une adresse e-mail.';
    public const SIMPLE_PATTERN = '/^(?:(?=.*[a-zA-Z])(?=.*[0-9]).+|[^\s@]+@[^\s@.]+(?:\.[^\s@.]+)+)$/D';
    public const STRONG_HELP = '12 caractères minimum. Choisissez un mot de passe robuste.';

    public static function requiresStrength(User $user): bool
    {
        return false;
    }
}
