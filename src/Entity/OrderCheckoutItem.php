<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class OrderCheckoutItem
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne(inversedBy: 'items'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private OrderCheckout $checkout;
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private SimType $simType;
    #[ORM\Column(length: 50)]
    private string $name;
    #[ORM\Column]
    private int $quantity;
    #[ORM\Column]
    private int $cardsPerBundle;
    #[ORM\Column]
    private int $unitPriceCents;
    #[ORM\Column]
    private int $baseUnitPriceCents;
    #[ORM\Column]
    private int $discountBasisPoints;

    public function __construct(OrderCheckout $checkout, array $line)
    {
        $this->checkout = $checkout;
        $this->simType = $line['type'];
        $this->name = $line['type']->getNom();
        $this->quantity = $line['quantity'];
        $this->cardsPerBundle = $line['cardsPerBundle'];
        $this->unitPriceCents = $line['unitPriceCents'];
        $this->baseUnitPriceCents = $line['baseUnitPriceCents'];
        $this->discountBasisPoints = $line['discountBasisPoints'];
    }
    public function getSimType(): SimType { return $this->simType; }
    public function getQuantity(): int { return $this->quantity; }
    public function getTypeName(): string { return $this->name; }
    public function getCardsPerBundle(): int { return $this->cardsPerBundle; }
    public function line(): array
    {
        return ['type' => $this->simType, 'name' => $this->name, 'quantity' => $this->quantity, 'cardsPerBundle' => $this->cardsPerBundle,
            'simQuantity' => $this->quantity * $this->cardsPerBundle, 'unitPriceCents' => $this->unitPriceCents,
            'baseUnitPriceCents' => $this->baseUnitPriceCents, 'discountBasisPoints' => $this->discountBasisPoints,
            'totalCents' => $this->quantity * $this->cardsPerBundle * $this->unitPriceCents];
    }
}
