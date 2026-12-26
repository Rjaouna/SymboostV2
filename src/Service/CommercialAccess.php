<?php
namespace App\Service;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class CommercialAccess
{
    public function __construct(private readonly Security $security) {}
    public function allowed(string $module): bool
    {
        $user = $this->security->getUser();
        return $user instanceof User && ($this->security->isGranted('ROLE_ADMIN') || $user->hasCommercialModule($module));
    }
    public function require(string $module): void
    {
        if (!$this->allowed($module)) throw new AccessDeniedException('Ce module commercial ne vous est pas attribué.');
    }
}
