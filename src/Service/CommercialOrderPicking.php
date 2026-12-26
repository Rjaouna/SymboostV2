<?php

namespace App\Service;

use App\Entity\{Chapelet, Commande, InvoiceOrderLink, User};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class CommercialOrderPicking
{
    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly CommercialAccess $access,
        private readonly OrderPreparationService $preparation,
        private readonly CommercialVisitCompletion $visits,
    ) {}

    private function pendingQuery(User $seller): \Doctrine\ORM\QueryBuilder
    {
        return $this->manager->createQueryBuilder()
            ->from(Commande::class, 'o')->join('o.user', 'u')->join('u.tournee', 't')->join('t.commercial', 'c')
            ->where('c.email = :email AND u.type = :type AND t.completed = false')
            ->andWhere('(t.status IS NULL OR t.status <> :closed) AND o.canalVente = :channel AND o.status IN (:statuses) AND o.gift = false')
            ->setParameter('email', $seller->getUserIdentifier())->setParameter('type', 'Revendeur')
            ->setParameter('closed', 'closed')->setParameter('channel', Commande::CANAL_CLIENT)
            ->setParameter('statuses', ['en_attente', 'en_cours']);
    }

    public function orders(User $seller): array
    {
        return $this->pendingQuery($seller)->select('o', 'u', 't', 'c')
            ->orderBy('o.createdAt', 'ASC')->addOrderBy('o.id', 'ASC')->getQuery()->getResult();
    }

    public function count(User $seller): int
    {
        return (int) $this->pendingQuery($seller)->select('COUNT(o.id)')->getQuery()->getSingleScalarResult();
    }

    public function assertAccess(Commande $order, User $seller): void
    {
        $this->access->require('pointage');
        $client = $order->getUser();
        $tour = $client?->getTournee();
        if ($order->isGift() || $order->getCanalVente() !== Commande::CANAL_CLIENT || $client?->getType() !== 'Revendeur'
            || !$tour || $tour->isCompleted() || $tour->getStatus() === 'closed'
            || $tour->getCommercial()?->getEmail() !== $seller->getUserIdentifier()) {
            throw new AccessDeniedException('Cette commande ne fait pas partie de votre tournée active.');
        }
    }

    public function scan(Commande $order, User $seller, Chapelet $bundle): Commande
    {
        return $this->manager->wrapInTransaction(function () use ($order, $seller, $bundle): Commande {
            $this->manager->refresh($order);
            $client = $order->getUser();
            $tour = $client?->getTournee();
            if (!$client || !$tour) throw new AccessDeniedException('Aucune tournée active pour ce client.');
            $this->visits->lock($tour);
            $this->manager->refresh($client, LockMode::PESSIMISTIC_WRITE);
            $this->manager->refresh($tour, LockMode::PESSIMISTIC_READ);
            $this->manager->refresh($order, LockMode::PESSIMISTIC_WRITE);
            $this->assertAccess($order, $seller);
            if ($client->getTournee()?->getId() !== $tour->getId()) throw new AccessDeniedException('L’affectation a changé.');
            $this->preparation->scanChapelet((string) $client->getCodeClient(), $bundle, $seller->getNomResponsable(), [$order->getId()]);
            $link = $this->manager->getRepository(InvoiceOrderLink::class)->findOneBy(['order' => $order]);
            if ($link !== null) {
                $this->manager->refresh($link, LockMode::PESSIMISTIC_WRITE);
                $link->confirm((int) $order->getQtevalidee(), $seller->getUserIdentifier());
            }
            $this->manager->flush();
            if (in_array($order->getStatus(), ['validee', 'livree'], true)) {
                $this->visits->complete($client, $tour);
            }
            return $order;
        });
    }
}
