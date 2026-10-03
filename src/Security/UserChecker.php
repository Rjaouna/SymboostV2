<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if (!$user instanceof User) {
            return;
        }

        if ($user->getType() === 'Revendeur' && (!$user->isVerified() || $user->getCodeClient() === null)) {
            throw new CustomUserMessageAuthenticationException(
                'Votre compte n’est pas actif. Contactez un administrateur SYM Boost.',
            );
        }
    }

    public function checkPostAuth(UserInterface $user): void
    {
    }
}
