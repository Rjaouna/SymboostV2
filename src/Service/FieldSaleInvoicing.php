<?php

namespace App\Service;

use App\Entity\{Commande, Facture, FieldSaleInvoice, User};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class FieldSaleInvoicing
{
    public const PAYMENT_METHODS = ['Espèces', 'Carte', 'Chèque', 'Virement'];

    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly CommercialWorkspace $workspace,
        private readonly InvoiceService $invoices,
        private readonly InvoiceNumberingService $numbering,
        private readonly CommercialVisitCompletion $visits,
    ) {}

    public function quote(User $client, User $seller, mixed $ids): array
    {
        $tour = $this->workspace->assertClientAccess($client);
        $orders = $this->orders($client, $seller, $this->ids($ids));
        return $this->summary($client, $orders, $tour?->getId());
    }

    /** Client lock is shared with scanning and monthly generation. Everything commits together. */
    public function issue(User $client, User $seller, array $data): FieldSaleInvoice
    {
        $id = $this->operationId($data['operationId'] ?? null);
        $ids = $this->ids($data['orderIds'] ?? null);
        $fingerprint = $data['fingerprint'] ?? null;
        $method = $data['paymentMethod'] ?? null;
        $received = $data['paymentReceived'] ?? null;
        if (!is_string($fingerprint) || !preg_match('/^[a-f0-9]{64}$/D', $fingerprint)
            || !is_string($method) || !in_array($method, [...self::PAYMENT_METHODS, 'Sans paiement'], true)
            || !is_bool($received) || ($data['deliveryConfirmed'] ?? false) !== true) {
            throw new \DomainException('Confirmez la remise des cartes et choisissez le mode et l’état du règlement.');
        }
        $hash = hash('sha256', json_encode([$ids, $fingerprint, $method, $received], JSON_THROW_ON_ERROR));

        $existing = $this->receipt($id, $client, $seller);
        if ($existing) return $this->sameReceipt($existing, $hash);
        $tour = $this->workspace->assertClientAccess($client);

        return $this->manager->getConnection()->transactional(function () use ($id, $client, $seller, $ids, $fingerprint, $method, $received, $hash, $tour): FieldSaleInvoice {
            if ($tour) $this->visits->lock($tour);
            $this->manager->refresh($client, LockMode::PESSIMISTIC_WRITE);
            // Look up after taking the lock: concurrent requests see the committed receipt.
            $receipt = $this->receipt($id, $client, $seller);
            if ($receipt !== null) {
                return $this->sameReceipt($receipt, $hash);
            }
            if ($tour) $this->manager->refresh($tour, LockMode::PESSIMISTIC_READ);
            if ($client->getTournee() && $client->getTournee()->getId() !== $tour?->getId()) $this->manager->refresh($client->getTournee(), LockMode::PESSIMISTIC_READ);
            $currentTour = $this->workspace->assertClientAccess($client);
            if ($currentTour?->getId() !== $tour?->getId()) throw new \DomainException('L’affectation du client a changé. Actualisez la tournée.');
            $orders = $this->orders($client, $seller, $ids, true);
            $summary = $this->summary($client, $orders, $tour?->getId());
            if (!hash_equals($summary['fingerprint'], $fingerprint)) throw new \DomainException('La vente a changé. Rouvrez le récapitulatif avant de confirmer.');
            if (($summary['totalCents'] === 0) !== ($method === 'Sans paiement') || ($summary['totalCents'] === 0 && !$received)) {
                throw new \DomainException('Le règlement ne correspond pas au montant de la vente.');
            }
            $invoice = (new Facture())->setClient($client)->setType('FAC')->setCreatedAt(new \DateTimeImmutable())
                ->setModePaiement($method)->setStatutPaiement($received ? 'Payé' : 'Non payé')
                ->setPaiementAt($received ? new \DateTimeImmutable() : null);
            $this->invoices->addSalesOrders($invoice, $orders);
            $this->numbering->assignNumber($invoice);
            foreach ($invoice->getOrderLinks() as $link) $link->confirm($link->getQuantity(), $seller->getUserIdentifier());
            foreach ($orders as $order) $order->setFactured(true);
            $receipt = new FieldSaleInvoice($id, $client, $seller, $invoice, $hash);
            if ($tour) $receipt->recordVisit($tour->getId(), $this->visits->complete($client, $tour, $ids));
            else $client->setLastVisite(new \DateTimeImmutable());
            $this->manager->persist($invoice);
            $this->manager->persist($receipt);
            $this->manager->flush();
            return $receipt;
        });
    }

    private function sameReceipt(FieldSaleInvoice $receipt, string $hash): FieldSaleInvoice
    {
        if (!hash_equals($receipt->getRequestHash(), $hash)) throw new \DomainException('Cette tentative a déjà été utilisée avec un autre règlement. Vérifiez la facture existante.');
        return $receipt;
    }

    /** A completed receipt remains readable even after a client leaves the active tour. */
    public function receipt(mixed $id, User $client, User $seller): ?FieldSaleInvoice
    {
        $receipt = $this->manager->find(FieldSaleInvoice::class, $this->operationId($id));
        if ($receipt && ($receipt->getClient()->getId() !== $client->getId() || $receipt->getSeller()->getId() !== $seller->getId())) {
            throw new AccessDeniedException('Cette validation ne vous appartient pas.');
        }
        return $receipt;
    }

    public function canRead(Facture $invoice, User $seller): bool
    {
        return $this->manager->getRepository(FieldSaleInvoice::class)->count(['invoice' => $invoice, 'seller' => $seller]) > 0;
    }

    private function orders(User $client, User $seller, array $ids, bool $lock = false): array
    {
        $builder = $this->manager->createQueryBuilder()->select('o')->from(Commande::class, 'o')
            ->where('o.id IN (:ids) AND o.user = :client')
            ->andWhere('o.canalVente = :channel AND o.status = :status')
            ->andWhere('(o.factured = false OR o.factured IS NULL) AND o.gift = false')
            ->setParameter('ids', $ids)->setParameter('client', $client)
            ->setParameter('channel', Commande::CANAL_TERRAIN)->setParameter('status', 'validee')
            ->orderBy('o.id', 'ASC');
        $query = FieldSaleOwnership::apply($builder, $seller)->getQuery();
        if ($lock) $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
        $orders = $query->getResult();
        if (count($orders) !== count($ids)) throw new \DomainException('Une vente sélectionnée est déjà facturée ou n’est plus disponible. Actualisez la livraison.');
        foreach ($orders as $order) {
            if ($lock) $this->manager->refresh($order);
            if ($order->getQte() < 1 || $order->getQtevalidee() !== $order->getQte()) throw new \DomainException('Toutes les cartes doivent être scannées avant la facturation.');
        }
        return $orders;
    }

    private function summary(User $client, array $orders, ?int $tourId): array
    {
        foreach ($orders as $order) if ($tourId !== null && $order->getFieldTour() && $order->getFieldTour()->getId() !== $tourId) {
            throw new \DomainException('Cette vente appartient à une autre tournée. Faites vérifier son affectation avant de la facturer.');
        }
        // The very same invoice builder supplies preview and final amounts (including VAT).
        $draft = (new Facture())->setClient($client);
        $this->invoices->addSalesOrders($draft, $orders);
        $lines = [];
        foreach ($draft->getLigneFactures() as $line) $lines[] = [
            'label' => $line->getDescription() ?: $line->getTypeCarteSim(), 'quantity' => $line->getQuantite(),
            'htCents' => (int) round($line->getMontantTotalHT() * 100),
            'discountHtCents' => $line->getOfferedDiscountHtCents(),
        ];
        $summary = ['tourId' => $tourId, 'client' => $client->getNomSociete() ?: $client->getNomResponsable(), 'code' => $client->getCodeClient(),
            'orderIds' => array_map(static fn (Commande $order): int => $order->getId(), $orders),
            'quantity' => array_sum(array_map(static fn (Commande $order): int => $order->getQte(), $orders)),
            'lines' => $lines, 'htCents' => (int) round($draft->getMontantHT() * 100),
            'vatCents' => (int) round($draft->getMontantTVA() * 100), 'totalCents' => (int) round($draft->getMontantTTC() * 100)];
        if ($summary['totalCents'] < 0) throw new \DomainException('Le montant de la vente doit être vérifié.');
        $summary['fingerprint'] = hash('sha256', json_encode($summary, JSON_THROW_ON_ERROR));
        return $summary;
    }

    private function ids(mixed $ids): array
    {
        if (!is_array($ids) || count($ids) < 1 || count($ids) > 500) throw new \DomainException('Sélectionnez au moins une vente à facturer.');
        $normalized = [];
        foreach ($ids as $id) {
            if ((!is_int($id) && !is_string($id)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id)) throw new \DomainException('La sélection des ventes est invalide.');
            $normalized[] = (int) $id;
        }
        $normalized = array_values(array_unique($normalized));
        sort($normalized, SORT_NUMERIC);
        return $normalized;
    }

    private function operationId(mixed $id): string
    {
        if (!is_string($id) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $id)) throw new \DomainException('La référence de validation est invalide. Rouvrez la livraison.');
        return $id;
    }
}
