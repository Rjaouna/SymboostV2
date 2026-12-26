<?php

namespace App\Service;

use App\Entity\User;
use App\Entity\Facture;
use App\Entity\SimType;
use App\Entity\LigneFacture;
use App\Entity\Commande;
use App\Repository\FactureRepository;
use Doctrine\ORM\EntityManagerInterface;

class InvoiceService
{
    /** Serialize monthly generation with bonus exchanges and other generators per account. */
    public function generateSalesInvoicesForMonth(\DateTimeImmutable $month): int
    {
        if (!$this->generationReadiness->isReady()) throw new \DomainException('La configuration de facturation est incomplète.');
        $start = $month->modify('first day of this month')->setTime(0, 0);
        $end = $start->modify('+1 month');
        $generated = 0;
        foreach ($this->entityManager->createQueryBuilder()->select('u')->from(User::class, 'u')->orderBy('u.id', 'ASC')->getQuery()->getResult() as $client) {
            $generated += $this->entityManager->wrapInTransaction(function () use ($client, $start, $end): int {
                $this->entityManager->refresh($client, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
                $orders = $this->entityManager->createQueryBuilder()->select('o')->from(Commande::class, 'o')
                    ->where('o.user = :client AND o.createdAt >= :start AND o.createdAt < :end')
                    ->andWhere('(o.factured = false OR o.factured IS NULL) AND o.gift = false AND o.status = :status')
                    ->andWhere('o.canalVente IN (:channels)')->setParameter('client', $client)
                    ->setParameter('start', $start)->setParameter('end', $end)->setParameter('status', 'validee')
                    ->setParameter('channels', [Commande::CANAL_CLIENT, Commande::CANAL_TERRAIN])
                    ->orderBy('o.id', 'ASC')->getQuery()->setLockMode(\Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE)->getResult();
                foreach ($orders as $order) $this->entityManager->refresh($order);
                if ($orders !== []) {
                    $invoice = (new Facture())->setClient($client)->setType('FAC')->setStatutPaiement('Non payé')->setModePaiement('Non défini');
                    $this->addSalesOrders($invoice, $orders);
                    $this->invoiceNumbering->assignNumber($invoice);
                    $this->entityManager->persist($invoice);
                    foreach ($orders as $order) $order->setFactured(true);
                }
                if (!$this->generateInvoiceForUser($client)) throw new \DomainException('La génération de l’avoir de bonus a échoué.');
                return $orders === [] ? 0 : 1;
            });
        }
        return $generated;
    }

    /** Reuse the monthly invoice, preserving legacy orders and snapshotting new product lines. */
    public function addSalesOrders(Facture $invoice, array $orders): void
    {
        $htCents = $vatCents = $legacyHtCents = $legacyVatCents = 0;
        $legacy = [];
        foreach ($orders as $order) {
            $invoice->addOrder($order);
            if (!$order->getRequestedItems()->isEmpty()) {
                foreach ($order->getRequestedItems() as $item) {
                    $lineHt = $item->getHtCents();
                    $discount = $item->getDiscountBasisPoints() > 0 ? ' - Remise '.number_format($item->getDiscountBasisPoints() / 100, 2, ',', '').' %' : '';
                    $line = (new LigneFacture())->setTypeCarteSim(mb_substr($item->getTypeName(), 0, 20))
                        ->setDescription($item->getTypeName().' - '.$order->getNumero().$discount)->setQuantite($item->getQuantity())
                        ->setPrixUnitaireHT($lineHt / 100 / $item->getQuantity())->setMontantTotalHT($lineHt / 100);
                    $invoice->addLigneFacture($line);
                    $htCents += $lineHt;
                    $vatCents += $item->getVatCents();
                }
            } else {
                $type = $order->getTypeSim();
                if ($type === null) { throw new \DomainException('Une commande ne contient aucun type de SIM facturable.'); }
                $reference = $order->getFieldReferenceCents();
                $amount = (int) round((float) $order->getTotal() * 100);
                $originalAmount = $amount;
                $historicalTtc = $order->getCanalVente() === Commande::CANAL_CLIENT && $order->getPriceBasis() === 'legacy';
                if ($historicalTtc) $amount = intdiv($amount * 5 + 3, 6);
                if ($order->isFieldGift() && ($amount !== 0 || ($reference !== null && $reference < 0))) throw new \DomainException('Le montant d’une vente offerte doit être vérifié.');
                $key = ($type->getId() ?? spl_object_id($type)).($order->isFieldGift() ? ':offered:'.($reference === null ? 'unknown' : 'known') : ':normal');
                $legacy[$key] ??= ['type' => $type, 'quantity' => 0, 'amount' => 0, 'offered' => $order->isFieldGift(), 'discount' => 0];
                $legacy[$key]['quantity'] += $order->getQte();
                $legacy[$key]['amount'] += $amount;
                if ($order->isFieldGift()) $legacy[$key]['discount'] += $reference ?? 0;
                $legacyHtCents += $amount;
                $legacyVatCents += $historicalTtc ? $originalAmount - $amount : intdiv($amount + 2, 5);
            }
        }
        foreach ($legacy as $item) {
            if ($item['quantity'] < 1) throw new \DomainException('Une commande contient une quantité non facturable.');
            $price = $item['amount'] / 100 / $item['quantity'];
            $line = (new LigneFacture())->setTypeCarteSim(mb_substr((string) $item['type']->getNom(), 0, 20))
                ->setQuantite($item['quantity'])->setPrixUnitaireHT($price)->setMontantTotalHT($item['amount'] / 100);
            if ($item['offered']) $line->setDescription('Offert en tournée')->setOfferedDiscountHtCents($item['discount']);
            $invoice->addLigneFacture($line);
        }
        $htCents += $legacyHtCents;
        $vatCents += $legacyVatCents;
        $invoice->setMontantHT($htCents / 100)->setMontantTVA($vatCents / 100)->setMontantTTC(($htCents + $vatCents) / 100);
    }

    /** @return array{invoice: Facture, creditNote: Facture} */
    public function createGiftDocuments(Commande $commande, \DateTimeImmutable $issuedAt): array
    {
        $quantity = (int) $commande->getQte();
        $htCents = (int) round((float) $commande->getMontantHt() * 100);
        $ttcCents = (int) round((float) $commande->getTotal() * 100);
        if (!$commande->isGift() || $quantity < 1 || $htCents <= 0 || $ttcCents < $htCents || $commande->getUser() === null) {
            throw new \DomainException('La commande cadeau ne contient pas de montants de facturation valides.');
        }

        $documents = [];
        foreach (['invoice' => 1, 'creditNote' => -1] as $key => $sign) {
            $document = (new Facture())->setClient($commande->getUser())->setCreatedAt($issuedAt)
                ->setType($sign === 1 ? 'FAC' : 'AVV')->setGift(true)
                ->setMontantHT($sign * $htCents / 100)->setMontantTVA($sign * ($ttcCents - $htCents) / 100)
                ->setMontantTTC($sign * $ttcCents / 100)->setModePaiement('Avoir cadeau')
                ->setStatutPaiement($sign === 1 ? 'Payé' : 'Imputé');
            if ($sign === 1) { $document->setPaiementAt($issuedAt); $document->addOrder($commande); }
            $line = (new LigneFacture())->setTypeCarteSim(mb_substr((string) $commande->getSimType(), 0, 20))
                ->setDescription('CADEAU - '.(string) $commande->getSimType().' - '.$commande->getNumero())
                ->setQuantite($quantity)->setPrixUnitaireHT($sign * $htCents / 100 / $quantity)
                ->setMontantTotalHT($sign * $htCents / 100);
            $document->addLigneFacture($line);
            $this->invoiceNumbering->assignNumber($document);
            $this->entityManager->persist($document);
            $documents[$key] = $document;
        }
        $documents['invoice']->addAvoir($documents['creditNote']);
        $commande->setFactured(true);
        return $documents;
    }

	private EntityManagerInterface $entityManager;
	private InvoiceGenerationReadiness $generationReadiness;

	public function __construct(
		EntityManagerInterface $entityManager,
		InvoiceGenerationReadiness $generationReadiness,
		private readonly FactureRepository $factureRepository,
		private readonly InvoiceNumberingService $invoiceNumbering,
	)
	{
		$this->entityManager = $entityManager;
		$this->generationReadiness = $generationReadiness;
	}

    /** Exchanges are credited once using the value frozen when bonus was spent. */
    public function generateInvoiceForUser(User $client): bool
    {
        if (!$this->generationReadiness->isReady()) return false;
        return $this->entityManager->wrapInTransaction(function () use ($client): bool {
            $this->entityManager->refresh($client, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
            if ($client->getSimUsages() instanceof \Doctrine\ORM\PersistentCollection) $client->getSimUsages()->setInitialized(false);
            $pending = [];
            foreach ($client->getSimUsages() as $usage) {
                if ($usage->getId() !== null) $this->entityManager->refresh($usage);
                if ($usage->getBonusChapelets() > 0) $pending[] = $usage;
            }
            if ($pending === []) return true;
            $invoice = (new Facture())->setClient($client)->setCreatedAt(new \DateTimeImmutable())->setType('AVV')
                ->setStatutPaiement('Non payé')->setModePaiement('Bonus');
            $invoice->setFactureOrigine($this->factureRepository->findLatestInvoiceForClientSince($client, new \DateTimeImmutable('first day of this month 00:00:00')));
            $ht = $ttc = 0;
            foreach ($pending as $usage) {
                $quantity = $usage->getBonusChapelets() * $usage->getCardsPerBundle();
                $lineTtc = $usage->getBonusTtcCents();
                $lineHt = intdiv($lineTtc * 5 + 3, 6);
                $type = $usage->getSimType();
                $invoice->addLigneFacture((new LigneFacture())->setTypeCarteSim(mb_substr((string) $type->getNom(), 0, 20))
                    ->setDescription('Échange de bonus - '.$type->getNom())->setQuantite($quantity)
                    ->setPrixUnitaireHT(-$lineHt / 100 / $quantity)->setMontantTotalHT(-$lineHt / 100));
                $ht += $lineHt;
                $ttc += $lineTtc;
                $usage->clearBonus();
            }
            $invoice->setMontantHT(-$ht / 100)->setMontantTVA(-($ttc - $ht) / 100)->setMontantTTC(-$ttc / 100);
            $this->invoiceNumbering->assignNumber($invoice);
            $this->entityManager->persist($invoice);
            return true;
        });
    }

    public function generateInvoicesForAllUsers(): bool
    {
        if (!$this->generationReadiness->isReady()) return false;
        foreach ($this->entityManager->getRepository(User::class)->findAll() as $user) $this->generateInvoiceForUser($user);
        return true;
    }
}
