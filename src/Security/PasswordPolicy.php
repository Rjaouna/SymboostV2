<?php

namespace App\Security;

use App\Entity\User;

final class PasswordPolicy
{
    public const SIMPLE_MIN_LENGTH = 6;
    public const STRONG_MIN_LENGTH = 12;
    public const SIMPLE_HELP = '6 caractères minimum. Aucun symbole, aucune majuscule ni minuscule imposés.';
    public const STRONG_HELP = '12 caractères minimum. Choisissez un mot de passe robuste.';

    public static function requiresStrength(User $user): bool
    {
        return $user->getType() !== 'Revendeur'
            || array_intersect(['ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_COMMERCIAL'], $user->getRoles()) !== [];
    }
}
