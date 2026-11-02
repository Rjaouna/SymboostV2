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
    #[ORM\Column]
    private int $validatedQuantity = 0;
    #[ORM\Column]
    private int $unitPriceCents;

    public function __construct(Commande $commande, SimType $type, int $quantity, int $unitPriceCents)
    {
        if ($quantity < 1 || $unitPriceCents < 0) { throw new \InvalidArgumentException('Ligne de commande invalide.'); }
        $this->commande = $commande;
        $this->simType = $type;
        $this->quantity = $quantity;
        $this->unitPriceCents = $unitPriceCents;
    }

    public function getId(): ?int { return $this->id; }
    public function getCommande(): Commande { return $this->commande; }
    public function getSimType(): SimType { return $this->simType; }
    public function getQuantity(): int { return $this->quantity; }
    public function getChapelets(): int { return intdiv($this->quantity, 5); }
    public function getValidatedQuantity(): int { return $this->validatedQuantity; }
    public function getRemaining(): int { return $this->quantity - $this->validatedQuantity; }
    public function getUnitPriceCents(): int { return $this->unitPriceCents; }
    public function getTotalCents(): int { return $this->quantity * $this->unitPriceCents; }
    public function getHtCents(): int { return intdiv($this->getTotalCents() * 5 + 3, 6); }
    public function prepare(int $quantity): void
    {
        if ($quantity < 1 || $quantity > $this->getRemaining()) { throw new \DomainException('La quantité scannée dépasse le reste à préparer pour ce type.'); }
        $this->validatedQuantity += $quantity;
    }
}
