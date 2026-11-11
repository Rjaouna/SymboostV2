<?php

namespace App\Service;

use App\Entity\{Facture, InvoiceOrderLink, User};
use Doctrine\DBAL\{ArrayParameterType, LockMode};
use Doctrine\ORM\EntityManagerInterface;

final class InvoiceFulfilment
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    /** Two scalar queries for the entire admin list; no client-side payload. */
    public function summaries(array $invoices): array
    {
        $ids = array_values(array_filter(array_map(static fn (Facture $invoice): ?int => $invoice->getType() === 'FAC' ? $invoice->getId() : null, $invoices)));
        if ($ids === []) return [];
        $db = $this->manager->getConnection();
        $totals = $db->fetchAllKeyValue('SELECT facture_id, SUM(quantite) FROM ligne_facture WHERE facture_id IN (?) GROUP BY facture_id', [$ids], [ArrayParameterType::INTEGER]);
        $rows = $db->fetchAllAssociative('SELECT l.invoice_id, l.quantity, l.delivered_quantity, c.qte, c.qtevalidee, c.status FROM invoice_order_link l JOIN commande c ON c.id = l.order_id JOIN facture f ON f.id = l.invoice_id AND f.client_id = c.user_id WHERE l.invoice_id IN (?)', [$ids], [ArrayParameterType::INTEGER]);
        $summary = [];
        foreach ($ids as $id) $summary[$id] = ['total' => (int) ($totals[$id] ?? 0), 'mapped' => 0, 'pointed' => 0, 'delivered' => 0, 'pointedKnown' => true, 'deliveryKnown' => true, 'linked' => false];
        foreach ($rows as $row) {
            $value = &$summary[$row['invoice_id']];
            $quantity = (int) $row['quantity'];
            $value['mapped'] += $quantity;
            $value['pointed'] += min($quantity, max(0, (int) $row['qtevalidee']));
            $value['delivered'] += min($quantity, max(0, (int) $row['delivered_quantity']));
            $value['pointedKnown'] = $value['pointedKnown'] && $row['qtevalidee'] !== null && (int) $row['qte'] === $quantity;
            $value['deliveryKnown'] = $value['deliveryKnown'] && $row['delivered_quantity'] !== null;
            unset($value);
        }
        foreach ($summary as &$value) $value['linked'] = $value['total'] > 0 && $value['mapped'] === $value['total'];
        return $summary;
    }

    /** @return list<InvoiceOrderLink> */
    public function links(Facture $invoice): array
    {
        return $this->manager->createQueryBuilder()->select('l, o, i, t')->from(InvoiceOrderLink::class, 'l')
            ->join('l.order', 'o')->leftJoin('o.requestedItems', 'i')->leftJoin('i.simType', 't')
            ->where('l.invoice = :invoice')->setParameter('invoice', $invoice)->orderBy('o.id', 'ASC')->getQuery()->getResult();
    }

    public function confirm(Facture $invoice, array $quantities, User $actor): void
    {
        $this->manager->getConnection()->transactional(function () use ($invoice, $quantities, $actor): void {
            $this->manager->refresh($invoice, LockMode::PESSIMISTIC_WRITE);
            $summary = $this->summaries([$invoice])[$invoice->getId()] ?? null;
            if ($invoice->getType() !== 'FAC' || $invoice->getClient() === null || !$summary || !$summary['linked']) throw new \DomainException('Cette facture doit être reliée à ses commandes avant de confirmer une livraison.');
            $links = $this->links($invoice);
            $targets = [];
            foreach ($links as $link) {
                $this->manager->refresh($link, LockMode::PESSIMISTIC_WRITE);
                $order = $link->getOrder();
                $this->manager->refresh($order, LockMode::PESSIMISTIC_WRITE);
                if ($order->getUser()?->getId() !== $invoice->getClient()?->getId() || $order->getStatus() === 'annulee'
                    || $order->getQte() !== $link->getQuantity()) throw new \DomainException('Le rattachement ou le statut d’une commande a changé. Rouvrez la livraison.');
                $raw = $quantities[$link->getId()] ?? null;
                $target = (is_int($raw) || is_string($raw)) ? filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) : false;
                if ($target === false || $target < ($link->getDeliveredQuantity() ?? 0) || $target > min($link->getQuantity(), (int) $order->getQtevalidee())) {
                    throw new \DomainException('Les quantités livrées doivent progresser sans dépasser les cartes pointées.');
                }
                $targets[$link->getId()] = $target;
            }
            if (count($quantities) !== count($targets)) throw new \DomainException('La sélection de commandes a changé. Rouvrez la livraison.');
            foreach ($links as $link) $link->confirm($targets[$link->getId()], $actor->getUserIdentifier());
            $this->manager->flush();
        });
    }
}
