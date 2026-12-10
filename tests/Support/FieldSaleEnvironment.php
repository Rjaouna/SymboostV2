<?php

namespace App\Tests\Support;

use App\Entity\User;
use App\Repository\{SymaBusinessConfigRepository, UserRepository};
use App\Service\{CommercialVisitCompletion, CommercialWorkspace, FieldSaleInvoicing, InvoiceNumberingService};
use Doctrine\ORM\EntityManager;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\User\UserInterface;

final class FieldSaleEnvironment
{
    public static function service(EntityManager $manager, User $seller): FieldSaleInvoicing
    {
        $security = new class($seller) extends Security {
            public function __construct(private User $seller) {}
            public function getUser(): ?UserInterface { return $this->seller; }
            public function isGranted(mixed $attributes, mixed $subject = null, ?AccessDecision $accessDecision = null): bool { return false; }
        };
        $registry = SurpriseGiftEnvironment::registry($manager);
        return new FieldSaleInvoicing($manager, new CommercialWorkspace($manager, new UserRepository($registry), $security),
            SurpriseGiftEnvironment::invoices($manager), new InvoiceNumberingService($manager->getConnection(), new SymaBusinessConfigRepository($registry)), new CommercialVisitCompletion($manager));
    }
}
