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
            if ($sign === 1) { $document->setPaiementAt($issuedAt); }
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

	// Générer la facture pour un utilisateur spécifique
	public function generateInvoiceForUser(User $client): bool
	{
		if (!$this->generationReadiness->isReady()) {
			return false;
		}

		// Récupérer tous les utilisateurs
		$types = $this->entityManager->getRepository(SimType::class)->findAll();
		$totalMontant = 0;
		$prixSimTypes = [];
		foreach ($types as $simType) {
			$prixSimTypes[$simType->getCode()] = $simType->getPrix();
		}


		// Les types de cartes et leurs prix
		$types = [
			'Sim5' => ['quantity' => $client->getSim5Bonus(), 'price' => $prixSimTypes['cartesim05']],
			'Sim10' => ['quantity' => $client->getSim10Bonus(), 'price' => $prixSimTypes['cartesim10']],
			'Sim15' => ['quantity' => $client->getSim15Bonus(), 'price' => $prixSimTypes['cartesim15']],
			'Sim20' => ['quantity' => $client->getSim20Bonus(), 'price' => $prixSimTypes['cartesim20']],
		];

		// Vérification : générer l'avoir uniquement s'il y a au moins une quantité non nulle
		$hasValue = array_reduce($types, fn($carry, $data) => $carry || $data['quantity'] > 0, false);


		if (!$hasValue) {
			// Si toutes les quantités sont nulles ou égales à zéro, on ne génère pas d'avoir
			return true;
		}

		// Créer la facture
		$facture = new Facture();
		$facture->setClient($client);
		$facture->setFactureOrigine($this->factureRepository->findLatestInvoiceForClientSince(
			$client,
			new \DateTimeImmutable('first day of this month 00:00:00'),
		));

		// Créer des lignes de facture pour chaque type de carte SIM
		foreach ($types as $type => $data) {
			if ($data['quantity'] > 0) {
				$ligneFacture = new LigneFacture();

				// Assigner le type de carte SIM à la ligne de facture
				$ligneFacture->setTypeCarteSim($type);

				// Assigner la quantité
				$ligneFacture->setQuantite($data['quantity'] * 5);

				// Assigner le prix unitaire HT
				$prixUnitaireHT = $data['price'];
				$ligneFacture->setPrixUnitaireHT($prixUnitaireHT);

				// Calculer le montant total HT pour cette ligne
				$montantTotalHT = $prixUnitaireHT * $data['quantity'];
				$ligneFacture->setMontantTotalHT(($montantTotalHT * ($data['quantity'] * 5)) * -1);

				// Ajouter la ligne de facture à la facture
				$facture->addLigneFacture($ligneFacture);

				// Ajouter le montant HT de cette ligne au total
				$totalMontant += $montantTotalHT;
			}
		}

		// Calcul du montant de la TVA et du montant TTC
		$facture->setMontantHT(($totalMontant * 5) * -1);
		$facture->setMontantTVA(($totalMontant * 0.2 * 5) * -1); // Par exemple, TVA à 20%
		$facture->setMontantTTC(($totalMontant * 1.2 * 5) * -1); // Montant TTC
		$facture->setType('AVV');
		$facture->setStatutPaiement('Non payé');
		$facture->setModePaiement('Non défini');
		$this->invoiceNumbering->assignNumber($facture);

		// Sauvegarder la facture dans la base de données
		$this->entityManager->persist($facture);
		$this->entityManager->flush();

		return true;
	}

	// Générer des factures pour tous les utilisateurs
	public function generateInvoicesForAllUsers(): bool
	{
		if (!$this->generationReadiness->isReady()) {
			return false;
		}

		// Récupérer tous les utilisateurs
		$users = $this->entityManager->getRepository(User::class)->findAll();

		foreach ($users as $user) {
			$this->generateInvoiceForUser($user);  // Appeler la méthode pour générer la facture pour chaque utilisateur
			// Réinitialiser les bonus de chaque utilisateur
			$user->setSim5Bonus(null);
			$user->setSim10Bonus(null);
			$user->setSim15Bonus(null);
			$user->setSim20Bonus(null);

			// Persister les modifications de l'utilisateur
			$this->entityManager->persist($user);
		}
		// Sauvegarder toutes les modifications en une seule transaction
		$this->entityManager->flush();

		return true;
	}

}
