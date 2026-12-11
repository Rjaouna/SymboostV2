<?php

namespace App\Entity;

use App\Repository\LigneFactureRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: LigneFactureRepository::class)]
class LigneFacture
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $description = null;

    #[ORM\Column]
    private ?int $quantite = null;

    #[ORM\Column]
    private ?float $prixUnitaireHT = null;

    #[ORM\Column]
    private ?float $montantTotalHT = null;

    /** Frozen value of a 100% tour gift discount; net accounting amounts stay unchanged. */
    #[ORM\Column(type: 'bigint', options: ['default' => 0])]
    private string $offeredDiscountHtCents = '0';

    public function getOfferedDiscountHtCents(): int { return (int) $this->offeredDiscountHtCents; }
    public function setOfferedDiscountHtCents(int $cents): static
    {
        if ($cents < 0 || $this->quantite < 1 || $this->montantTotalHT !== 0.0 || $this->prixUnitaireHT !== 0.0) {
            throw new \DomainException('La remise offerte exige une ligne gratuite et un montant de référence positif ou nul.');
        }
        $this->offeredDiscountHtCents = (string) $cents;
        return $this;
    }
    public function getGrossMontantHT(): float { return ((int) round(($this->montantTotalHT ?? 0) * 100) + $this->getOfferedDiscountHtCents()) / 100; }
    public function getDisplayUnitPriceHT(): float
    {
        return $this->getOfferedDiscountHtCents() > 0 ? $this->getGrossMontantHT() / $this->quantite : ($this->prixUnitaireHT ?? 0);
    }

    #[ORM\ManyToOne(inversedBy: 'ligneFactures')]
    private ?Facture $facture = null;

    #[ORM\Column(length: 20)]
    private ?string $typeCarteSim = null;

    public function getId(): ?int
    {
        return $this->id;
    }

  

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getQuantite(): ?int
    {
        return $this->quantite;
    }

    public function setQuantite(int $quantite): static
    {
        $this->quantite = $quantite;

        return $this;
    }

    public function getPrixUnitaireHT(): ?float
    {
        return $this->prixUnitaireHT;
    }

    public function setPrixUnitaireHT(float $prixUnitaireHT): static
    {
        $this->prixUnitaireHT = $prixUnitaireHT;

        return $this;
    }

    public function getMontantTotalHT(): ?float
    {
        return $this->montantTotalHT;
    }

    public function setMontantTotalHT(float $montantTotalHT): static
    {
        $this->montantTotalHT = $montantTotalHT;

        return $this;
    }

    public function getFacture(): ?Facture
    {
        return $this->facture;
    }

    public function setFacture(?Facture $facture): static
    {
        $this->facture = $facture;

        return $this;
    }

    public function getTypeCarteSim(): ?string
    {
        return $this->typeCarteSim;
    }

    public function setTypeCarteSim(string $typeCarteSim): static
    {
        $this->typeCarteSim = $typeCarteSim;

        return $this;
    }
    
    
}
