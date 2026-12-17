<?php

namespace App\Service;

use App\Entity\{CarteSim, Chapelet, Commande, LignesCommande, Tournee, Usage, User};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** Atomically cancels an unbilled field sale and releases its complete scanned bundle. */
final class FieldSaleCancellation
{
    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly CommercialWorkspace $workspace,
        private readonly CommercialVisitCompletion $visits,
    ) {}

    public function cancel(User $client, User $seller, int $orderId): array
    {
        $candidate = $this->ownedSale($client, $seller, $orderId);
        if ($candidate === null) throw new AccessDeniedException('Cette vente n’est pas accessible.');

        if ($candidate->getStatus() === 'annulee' && $candidate->getFieldCancelledAt() !== null) {
            return $this->result($candidate, true);
        }

        $saleTourId = $candidate->getFieldTour()?->getId();
        $clientTourId = $client->getTournee()?->getId();
        $lockTour = $saleTourId !== null ? $candidate->getFieldTour() : $client->getTournee();

        return $this->manager->getConnection()->transactional(function () use ($client, $seller, $orderId, $saleTourId, $clientTourId, $lockTour): array {
            // Match invoice/visit lock ordering: tour mutex, client row, then sale and stock.
            if ($lockTour !== null) $this->visits->lock($lockTour);
            $this->manager->refresh($client, LockMode::PESSIMISTIC_WRITE);
            if ($lockTour !== null) $this->manager->refresh($lockTour, LockMode::PESSIMISTIC_READ);

            $currentTour = $client->getTournee();
            if ($currentTour !== null && $currentTour->getId() !== $clientTourId) {
                throw new \DomainException('L’affectation du client a changé. Actualisez la livraison avant d’annuler.');
            }
            if ($currentTour !== null && $lockTour !== null && $currentTour->getId() !== $lockTour->getId()) {
                throw new \DomainException('La tournée du client a changé. Actualisez la livraison avant d’annuler.');
            }
            $accessibleTour = $this->workspace->assertClientAccess($client);

            $sale = $this->ownedSale($client, $seller, $orderId, true);
            if ($sale === null) throw new AccessDeniedException('Cette vente n’est pas accessible.');
            $this->manager->refresh($sale, LockMode::PESSIMISTIC_WRITE);

            if ($sale->getFieldCancelledAt() !== null && $sale->getStatus() === 'annulee') {
                return $this->result($sale, true);
            }
            if ($sale->getFieldTour()?->getId() !== $saleTourId || $saleTourId !== null && $saleTourId !== $lockTour?->getId()) {
                throw new \DomainException('La tournée associée à cette vente a changé. Actualisez la livraison avant d’annuler.');
            }
            if ($sale->getFieldTour() !== null) {
                $tour = $sale->getFieldTour();
                $this->manager->refresh($tour, LockMode::PESSIMISTIC_READ);
                if ($tour->isCompleted() || $tour->getStatus() === 'closed' || $client->isDelivered()
                    || $client->getTournee()?->getId() !== $tour->getId() || $accessibleTour?->getId() !== $tour->getId()) {
                    throw new \DomainException('Cette visite n’est plus ouverte. Une vente terrain ne peut être annulée qu’avant la clôture de la visite.');
                }
            }
            if ($sale->getStatus() !== 'validee' || $sale->isFactured() === true || !$sale->isVenteTerrain()) {
                throw new \DomainException('Seule une vente terrain validée et non facturée peut être annulée.');
            }

            return $this->cancelLockedSale($sale, $client, $seller, $sale->getFieldTour());
        });
    }

    /** Cancel unbilled field sales belonging to a client who is still unvisited during tour cancellation. */
    public function cancelRemainingTourSales(Tournee $tour, User $client, ?User $actor): int
    {
        if ($client->isDelivered() || $client->getTournee()?->getId() !== $tour->getId()) {
            throw new \DomainException('Le client n’est plus en attente sur cette tournée. Aucune vente n’a été annulée.');
        }

        $ids = $this->manager->createQueryBuilder()->select('o.id')->from(Commande::class, 'o')->join('o.user', 'owner')
            ->where('o.user = :client AND o.canalVente = :channel')
            ->andWhere('(o.factured = false OR o.factured IS NULL) AND o.status <> :cancelled')
            ->andWhere('(o.fieldTour = :tour OR (o.fieldTour IS NULL AND owner.tournee = :tour))')
            ->setParameter('client', $client)->setParameter('tour', $tour)
            ->setParameter('channel', Commande::CANAL_TERRAIN)->setParameter('cancelled', 'annulee')
            ->orderBy('o.id', 'ASC')->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getScalarResult();

        if ($ids && $actor === null) throw new \DomainException('Un administrateur doit être identifié pour annuler les ventes terrain. Aucune tournée n’a été modifiée.');

        foreach ($ids as $row) {
            $sale = $this->manager->find(Commande::class, (int) $row['id']);
            if (!$sale instanceof Commande) throw new \DomainException('Une vente terrain a changé pendant l’annulation. Actualisez puis réessayez.');
            $this->manager->refresh($sale, LockMode::PESSIMISTIC_WRITE);
            if ($sale->getUser()?->getId() !== $client->getId()
                || $sale->getFieldTour() !== null && $sale->getFieldTour()?->getId() !== $tour->getId()) {
                throw new \DomainException('Une vente n’est plus rattachée au client et à la tournée attendus. Aucune tournée n’a été modifiée.');
            }
            try {
                $this->cancelLockedSale($sale, $client, $actor, $tour);
            } catch (\DomainException $error) {
                throw new \DomainException(sprintf(
                    'Tournée #%d, client %s, vente %s : %s Aucune tournée n’a été modifiée.',
                    $tour->getId(), $client->getCodeClient() ?? $client->getId(),
                    $sale->getNumero() ?? $sale->getId(), $error->getMessage()
                ), 0, $error);
            }
        }

        return count($ids);
    }

    /** Shared stock and tariff rollback for both the seller action and admin tour cancellation. */
    private function cancelLockedSale(Commande $sale, User $client, User $actor, ?Tournee $counterTour): array
    {
        if ($sale->getStatus() !== 'validee' || $sale->isFactured() === true || !$sale->isVenteTerrain()) {
            throw new \DomainException('Seule une vente terrain validée et non facturée peut être annulée. Aucune tournée n’a été modifiée.');
        }

        $type = $sale->getTypeSim();
        if ($type === null) throw new \DomainException('Le type de carte de cette vente est manquant. Aucune modification n’a été effectuée.');
        $this->manager->refresh($type, LockMode::PESSIMISTIC_READ);

        $lines = $this->manager->getRepository(LignesCommande::class)->findBy(['commande' => $sale], ['id' => 'ASC']);
        $quantity = (int) $sale->getQte();
        if ($quantity < 1 || count($lines) !== $quantity) {
            throw new \DomainException('Les cartes associées à cette vente sont incomplètes. Le stock n’a pas été modifié.');
        }

        $lineCards = [];
        $bundle = null;
        foreach ($lines as $line) {
            $card = $line->getCartesSims();
            if ($card === null) throw new \DomainException('Une carte associée à cette vente est introuvable. Le stock n’a pas été modifié.');
            $this->manager->refresh($card, LockMode::PESSIMISTIC_WRITE);
            $cardBundle = $card->getChapelet();
            if ($cardBundle === null) throw new \DomainException('Le chapelet d’une carte est manquant. Le stock n’a pas été modifié.');
            if ($bundle !== null && $bundle->getId() !== $cardBundle->getId()) {
                throw new \DomainException('Cette vente référence plusieurs chapelets. Le stock n’a pas été modifié.');
            }
            $bundle = $cardBundle;
            $lineCards[$card->getId()] = $card;
        }

        if (!$bundle instanceof Chapelet) throw new \DomainException('Le chapelet associé à cette vente est introuvable.');
        $this->manager->refresh($bundle, LockMode::PESSIMISTIC_WRITE);
        $bundleCards = $this->manager->createQueryBuilder()->select('c')->from(CarteSim::class, 'c')
            ->where('c.chapelet = :bundle')->setParameter('bundle', $bundle)->orderBy('c.id', 'ASC')
            ->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getResult();
        if (count($bundleCards) !== $bundle->getCardsPerBundle() || count($bundleCards) !== $quantity
            || count($lineCards) !== $quantity || $bundle->getTypeCartes()?->getId() !== $type->getId()
            || !$bundle->isReserved()) {
            throw new \DomainException('Le chapelet ou son stock ne correspond plus à la vente. Aucune modification n’a été effectuée.');
        }

        foreach ($bundleCards as $card) {
            $this->manager->refresh($card, LockMode::PESSIMISTIC_WRITE);
            if (!isset($lineCards[$card->getId()]) || !$card->isReserved()
                || $card->getPurchasedBy()?->getId() !== $client->getId()
                || $card->getUser()?->getId() !== $client->getId()
                || $card->getCanalVente() !== 'Vente Terrain'
                || $card->getType()?->getId() !== $type->getId()) {
                throw new \DomainException('Le stock a changé depuis ce scan. Aucune modification n’a été effectuée.');
            }
        }

        $counterAdjusted = $counterTour !== null ? $this->releaseTourUsage($sale, $client, $type, $quantity) : null;
        foreach ($lines as $line) $line->setCartesSims(null);
        foreach ($bundleCards as $card) $card->setReserved(false)->setPurchasedBy(null)->setUser(null)->setCanalVente(null)->setSoldBy(null);
        $bundle->setReserved(false)->setSoldBy(null);
        $sale->cancelFieldSale($actor);
        $this->manager->flush();

        return $this->result($sale, false, $counterAdjusted);
    }

    private function releaseTourUsage(Commande $sale, User $client, \App\Entity\SimType $type, int $quantity): bool
    {
        $usages = $this->manager->getRepository(Usage::class)->findBy(['user' => $client, 'type' => $type], ['id' => 'ASC']);
        foreach ($usages as $usage) $this->manager->refresh($usage, LockMode::PESSIMISTIC_WRITE);
        $usage = $usages[0] ?? null;
        if ($usage === null || $usage->getConsomation() < 0) {
            throw new \DomainException('Le compteur tarifaire est introuvable ou incohérent. Le stock n’a pas été modifié.');
        }

        if ($sale->getFieldCounterGeneration() !== null && $sale->getFieldCounterGeneration() === $usage->getCounterGeneration()) {
            if ($usage->getConsomation() < $quantity) {
                throw new \DomainException('Le compteur tarifaire ne permet pas de vérifier cette annulation. Le stock n’a pas été modifié.');
            }
            $usage->setConsomation($usage->getConsomation() - $quantity);
            return true;
        }
        return false;
    }

    private function ownedSale(User $client, User $seller, int $orderId, bool $lock = false): ?Commande
    {
        $query = $this->manager->createQueryBuilder()->select('o')->from(Commande::class, 'o')
            ->where('o.id = :id AND o.user = :client AND o.canalVente = :channel')
            ->setParameter('id', $orderId)->setParameter('client', $client)->setParameter('channel', Commande::CANAL_TERRAIN);
        FieldSaleOwnership::apply($query, $seller);
        $ormQuery = $query->getQuery();
        if ($lock) $ormQuery->setLockMode(LockMode::PESSIMISTIC_WRITE);
        $sale = $ormQuery->getOneOrNullResult();
        if ($sale !== null && $lock) $this->manager->refresh($sale, LockMode::PESSIMISTIC_WRITE);
        return $sale;
    }

    private function result(Commande $sale, bool $alreadyCancelled, ?bool $counterAdjusted = null): array
    {
        return [
            'cancelled' => true,
            'alreadyCancelled' => $alreadyCancelled,
            'orderId' => $sale->getId(),
            'orderNumber' => $sale->getNumero(),
            'quantity' => $sale->getQte(),
            'message' => $alreadyCancelled ? 'Cette vente était déjà annulée.' : match ($counterAdjusted) {
                true => 'Vente annulée. Le chapelet a été remis en stock et le compteur tarifaire ajusté.',
                false => 'Vente annulée et chapelet remis en stock. Le compteur tarifaire appartient à une période antérieure et a été conservé.',
                null => 'Vente annulée. Le chapelet a été remis en stock.',
            },
        ];
    }
}
