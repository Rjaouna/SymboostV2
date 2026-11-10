<?php

namespace App\Service;

use App\Entity\{CarteSim, PendingSimCards};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class StockCardEditor
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    /** @param non-empty-list<CarteSim> $cards One existing card or a batch of new cards in one bundle. */
    public function store(array $cards): void
    {
        if ($cards === [] || count($cards) > 1000) throw new \DomainException('La sélection de cartes est invalide.');
        $this->manager->wrapInTransaction(function () use ($cards): void {
            $bundle = $cards[0]->getChapelet();
            $type = $cards[0]->getType();
            if ($bundle === null || $type === null) throw new \DomainException('Choisissez un type et un chapelet existant.');
            $this->manager->refresh($type, LockMode::PESSIMISTIC_READ);
            $this->manager->refresh($bundle, LockMode::PESSIMISTIC_WRITE);
            if ($bundle->isReserved() || $bundle->getTypeCartes()?->getId() !== $type->getId()) throw new \DomainException('Le chapelet est réservé ou appartient à un autre type.');
            $serials = $ids = [];
            foreach ($cards as $card) {
                if ($card->getType()?->getId() !== $type->getId() || $card->getChapelet()?->getId() !== $bundle->getId()) throw new \DomainException('Toutes les cartes doivent appartenir au même type et chapelet.');
                $serial = (string) $card->getSerialNumber();
                if (!preg_match('/^\d{19}$/D', $serial) || isset($serials[$serial])) throw new \DomainException('Chaque numéro de série doit être distinct et contenir 19 chiffres.');
                $serials[$serial] = true;
                if ($card->getId() !== null) {
                    $this->manager->lock($card, LockMode::PESSIMISTIC_WRITE);
                    $current = $this->manager->getConnection()->fetchAssociative('SELECT reserved, purchased_by_id, user_id, serial_number FROM carte_sim WHERE id = ?', [$card->getId()]);
                    if (!$current || $current['reserved'] || $current['purchased_by_id'] !== null || $current['user_id'] !== null
                        || $this->manager->getRepository(\App\Entity\LignesCommande::class)->count(['cartesSims' => $card]) > 0
                        || $this->manager->getRepository(PendingSimCards::class)->count(['serialNumber' => $current['serial_number']]) > 0) {
                        throw new \DomainException('Cette carte est déjà attribuée ou rattachée à une commande et ne peut plus être modifiée.');
                    }
                    $ids[] = $card->getId();
                }
                if ($card->isReserved() !== ($card->getPurchasedBy() !== null)) throw new \DomainException('Une carte attribuée doit avoir un revendeur ; une carte libre ne peut pas en avoir.');
                $assignee = $card->getPurchasedBy();
                if ($assignee !== null && ($assignee->getType() !== 'Revendeur' || !$assignee->isVerified() || !$assignee->getCodeClient())) throw new \DomainException('Choisissez un revendeur actif.');
                $card->setUser($card->getPurchasedBy());
            }
            $query = $this->manager->createQueryBuilder()->select('COUNT(c.id)')->from(CarteSim::class, 'c')->where('c.chapelet = :bundle')->setParameter('bundle', $bundle);
            if ($ids !== []) $query->andWhere('c.id NOT IN (:ids)')->setParameter('ids', $ids);
            $occupied = (int) $query->getQuery()->getSingleScalarResult();
            $pending = $this->manager->getRepository(PendingSimCards::class)->count(['chapelet' => $bundle, 'migrated' => false]);
            if ($occupied + $pending + count($cards) > $bundle->getCardsPerBundle()) throw new \DomainException('La capacité du chapelet serait dépassée. Utilisez un chapelet disposant de places libres.');
            $duplicates = $this->manager->createQueryBuilder()->select('COUNT(c.id)')->from(CarteSim::class, 'c')->where('c.serialNumber IN (:serials)')->setParameter('serials', array_keys($serials));
            if ($ids !== []) $duplicates->andWhere('c.id NOT IN (:ids)')->setParameter('ids', $ids);
            if ((int) $duplicates->getQuery()->getSingleScalarResult() > 0) throw new \DomainException('Un numéro de série existe déjà dans le stock.');
            if ($this->manager->getRepository(PendingSimCards::class)->count(['serialNumber' => array_keys($serials)]) > 0) throw new \DomainException('Un numéro figure déjà dans un import. Utilisez la publication des cartes importées.');
            foreach ($cards as $card) $this->manager->persist($card);
        });
    }

    public function remove(CarteSim $card): void
    {
        $this->manager->wrapInTransaction(function () use ($card): void {
            if ($type = $card->getType()) $this->manager->refresh($type, LockMode::PESSIMISTIC_READ);
            if ($bundle = $card->getChapelet()) $this->manager->refresh($bundle, LockMode::PESSIMISTIC_WRITE);
            $this->manager->refresh($card, LockMode::PESSIMISTIC_WRITE);
            if ($card->isReserved() || $card->getPurchasedBy() !== null || $card->getUser() !== null
                || $this->manager->getRepository(\App\Entity\LignesCommande::class)->count(['cartesSims' => $card]) > 0
                || $this->manager->getRepository(PendingSimCards::class)->count(['serialNumber' => $card->getSerialNumber()]) > 0) {
                throw new \DomainException('Cette carte est attribuée ou rattachée à un historique et ne peut pas être supprimée.');
            }
            $this->manager->remove($card);
        });
    }
}
