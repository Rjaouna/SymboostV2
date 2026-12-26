<?php

namespace App\Service;

use App\Entity\CarteSim;
use App\Entity\Chapelet;
use App\Entity\Commande;
use App\Entity\LignesCommande;
use App\Entity\SimType;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class OrderPreparationService
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    public function scanChapelet(string $client, Chapelet $chapelet, ?string $actor, array $orderIds = []): array
    {
        return $this->manager->wrapInTransaction(function () use ($client, $chapelet, $actor, $orderIds): array {
            $order = $this->nextOrder($client, $chapelet->getTypeCartes(), $chapelet->getCardsPerBundle(), $orderIds);
            $this->manager->refresh($chapelet, LockMode::PESSIMISTIC_WRITE);
            if ($chapelet->isReserved()) { throw new \DomainException('Le chapelet est déjà réservé.'); }
            $cards = $this->manager->createQueryBuilder()->select('s')->from(CarteSim::class, 's')->where('s.chapelet = :chapelet')
                ->setParameter('chapelet', $chapelet)->orderBy('s.id', 'ASC')->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getResult();
            if (count($cards) !== $chapelet->getCardsPerBundle()) { throw new \DomainException(sprintf('Le chapelet doit contenir exactement %d cartes SIM.', $chapelet->getCardsPerBundle())); }
            foreach ($order->getPreparationLines() as $line) {
                if ($line['type']->getId() === $chapelet->getTypeCartes()->getId() && $line['cardsPerBundle'] !== $chapelet->getCardsPerBundle()) {
                    throw new \DomainException('Le conditionnement de ce chapelet ne correspond pas à celui de la commande.');
                }
            }
            $this->attach($order, $chapelet->getTypeCartes(), $cards, $actor);
            $chapelet->setReserved(true)->setSoldBy($actor);
            return ['order' => $order, 'cards' => $cards];
        });
    }

    public function scanCard(string $client, CarteSim $card, ?string $actor): Commande
    {
        return $this->manager->wrapInTransaction(function () use ($client, $card, $actor): Commande {
            $order = $this->nextOrder($client, $card->getType(), 1);
            $this->attach($order, $card->getType(), [$card], $actor);
            return $order;
        });
    }

    public function complete(Commande $order, ?string $actor): void
    {
        $this->manager->wrapInTransaction(function () use ($order, $actor): void {
            $this->refresh($order);
            if (!in_array($order->getStatus(), ['en_attente', 'en_cours'], true)) { throw new \DomainException('Cette commande n’est plus ouverte à la préparation.'); }
            foreach ($order->getPreparationLines() as $line) {
                if ($line['remaining'] < 1) { continue; }
                $cards = $this->manager->createQueryBuilder()->select('s')->from(CarteSim::class, 's')->where('s.type = :type AND s.reserved = false')
                    ->setParameter('type', $line['type'])->orderBy('s.id', 'ASC')->setMaxResults($line['remaining'])->getQuery()
                    ->getResult();
                if (count($cards) < $line['remaining']) { throw new \DomainException('Stock insuffisant pour '.$line['type']->getNom().'. Aucune préparation supplémentaire n’a été enregistrée.'); }
                $this->attach($order, $line['type'], $cards, $actor);
            }
        });
    }

    private function nextOrder(string $client, SimType $type, int $quantity, array $orderIds = []): Commande
    {
        $query = $this->manager->createQueryBuilder()->select('c')->from(Commande::class, 'c')->leftJoin('c.requestedItems', 'i')
            ->where('c.code_client = :client AND c.status IN (:statuses) AND c.canalVente = :channel AND c.gift = false')
            ->andWhere('((i.simType = :type AND i.quantity - i.validatedQuantity >= :quantity) OR (c.requestedItems IS EMPTY AND c.TypeSim = :type AND c.qte - COALESCE(c.qtevalidee, 0) >= :quantity))')
            ->setParameter('client', $client)->setParameter('channel', Commande::CANAL_CLIENT)->setParameter('statuses', ['en_attente', 'en_cours'])->setParameter('type', $type)->setParameter('quantity', $quantity)
            ->orderBy('c.createdAt', 'ASC')->addOrderBy('c.id', 'ASC')->setMaxResults(1);
        if ($orderIds !== []) $query->andWhere('c.id IN (:orderIds)')->setParameter('orderIds', $orderIds);
        $order = $query->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
        if ($order === null) { throw new \DomainException('Aucune commande ouverte n’attend cette quantité de '.$type->getNom().'.'); }
        $this->refresh($order);
        return $order;
    }

    private function refresh(Commande $order): void
    {
        $this->manager->refresh($order, LockMode::PESSIMISTIC_WRITE);
        foreach ($order->getRequestedItems() as $item) { $this->manager->refresh($item); }
    }

    private function attach(Commande $order, SimType $type, array $cards, ?string $actor): void
    {
        $bundles = [];
        foreach ($cards as $card) if ($bundle = $card->getChapelet()) $bundles[$bundle->getId()] = $bundle;
        ksort($bundles);
        foreach ($bundles as $bundle) {
            $this->manager->refresh($bundle, LockMode::PESSIMISTIC_WRITE);
            if ($bundle->isReserved()) throw new \DomainException('Un chapelet sélectionné est déjà réservé.');
        }
        $price = null;
        foreach ($order->getPreparationLines() as $line) { if ($line['type']->getId() === $type->getId()) { $price = $line['unitPrice']; break; } }
        foreach ($cards as $card) {
            $this->manager->refresh($card, LockMode::PESSIMISTIC_WRITE);
            if ($card->isReserved() || $card->getPurchasedBy() !== null || $card->getType()->getId() !== $type->getId()) { throw new \DomainException('Une carte de ce chapelet est déjà réservée ou de type incorrect.'); }
        }
        $order->recordPrepared($type, count($cards));
        foreach ($cards as $card) {
            $line = (new LignesCommande())->setCommande($order)->setNumeroCommande($order->getNumero())->setCartesSims($card)
                ->setTypeSim($type)->setPrixUnitaire((string) $price)->setSerialNumber($card->getSerialNumber());
            $order->addLignesCommande($line);
            $card->setReserved(true)->setPurchasedBy($order->getUser())->setUser($order->getUser())->setCanalVente('Vente via Application')->setSoldBy($actor);
            $this->manager->persist($line);
        }
        $ids = array_map(static fn (CarteSim $card): int => $card->getId(), $cards);
        foreach ($bundles as $bundle) {
            $remaining = (int) $this->manager->createQueryBuilder()->select('COUNT(c.id)')->from(CarteSim::class, 'c')
                ->where('c.chapelet = :bundle AND c.reserved = false AND c.id NOT IN (:ids)')
                ->setParameter('bundle', $bundle)->setParameter('ids', $ids)->getQuery()->getSingleScalarResult();
            if ($remaining === 0) $bundle->setReserved(true)->setSoldBy($actor);
        }
    }
}
