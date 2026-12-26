<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'commande_item_type', columns: ['commande_id', 'sim_type_id'])]
class CommandeItem
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne(inversedBy: 'requestedItems'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Commande $commande;
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private SimType $simType;
    #[ORM\Column]
    private int $quantity;
    #[ORM\Column(options: ['default' => 5])]
    private int $cardsPerBundle = 5;
    #[ORM\Column]
    private int $validatedQuantity = 0;
    #[ORM\Column]
    private int $unitPriceCents;

    #[ORM\Column(nullable: true)]
    private ?int $baseUnitPriceCents = null;
    #[ORM\Column(options: ['default' => 0])]
    private int $discountBasisPoints = 0;
    #[ORM\Column(length: 50, nullable: true)]
    private ?string $typeName = null;

    public function __construct(Commande $commande, SimType $type, int $quantity, int $unitPriceCents, ?int $baseUnitPriceCents = null, int $discountBasisPoints = 0, ?int $cardsPerBundle = null, ?string $typeName = null)
    {
        if ($quantity < 1 || $unitPriceCents < 0) { throw new \InvalidArgumentException('Ligne de commande invalide.'); }
        $this->commande = $commande;
        $this->simType = $type;
        $this->quantity = $quantity;
        $this->cardsPerBundle = $cardsPerBundle ?? $type->getCardsPerBundle();
        $this->unitPriceCents = $unitPriceCents;
        if ($discountBasisPoints < 0 || $discountBasisPoints > 10000 || ($baseUnitPriceCents !== null && $baseUnitPriceCents < $unitPriceCents)) throw new \InvalidArgumentException('Réduction invalide.');
        $this->baseUnitPriceCents = $baseUnitPriceCents ?? $unitPriceCents;
        $this->discountBasisPoints = $discountBasisPoints;
        $this->typeName = $typeName ?? $type->getNom();
    }

    public function getId(): ?int { return $this->id; }
    public function getCommande(): Commande { return $this->commande; }
    public function getSimType(): SimType { return $this->simType; }
    public function getQuantity(): int { return $this->quantity; }
    public function getCardsPerBundle(): int { return $this->cardsPerBundle; }
    public function getChapelets(): int { return intdiv($this->quantity, $this->cardsPerBundle); }
    public function getValidatedQuantity(): int { return $this->validatedQuantity; }
    public function getRemaining(): int { return $this->quantity - $this->validatedQuantity; }
    public function getUnitPriceCents(): int { return $this->unitPriceCents; }
    public function getBaseUnitPriceCents(): int { return $this->baseUnitPriceCents ?? $this->unitPriceCents; }
    public function getDiscountBasisPoints(): int { return $this->discountBasisPoints; }
    public function getTypeName(): string { return $this->typeName ?? (string) $this->simType->getNom(); }
    public function getTotalCents(): int { return $this->quantity * $this->unitPriceCents; }
    public function getDisplayUnitPriceHtCents(): int
    {
        return $this->commande->getPriceBasis() === 'ht' ? $this->unitPriceCents : intdiv($this->unitPriceCents * 5 + 3, 6);
    }
    public function getHtCents(): int { return $this->commande->getPriceBasis() === 'ht' ? $this->getTotalCents() : intdiv($this->getTotalCents() * 5 + 3, 6); }
    public function getVatCents(): int { return $this->commande->getPriceBasis() === 'ht' ? intdiv($this->getHtCents() + 2, 5) : $this->getTotalCents() - $this->getHtCents(); }
    public function prepare(int $quantity): void
    {
        if ($quantity < 1 || $quantity > $this->getRemaining()) { throw new \DomainException('La quantité scannée dépasse le reste à préparer pour ce type.'); }
        $this->validatedQuantity += $quantity;
    }
}
