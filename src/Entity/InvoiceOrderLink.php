<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class InvoiceOrderLink
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne(inversedBy: 'orderLinks'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Facture $invoice;
    #[ORM\OneToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Commande $order;
    #[ORM\Column]
    private int $quantity;
    #[ORM\Column(nullable: true)]
    private ?int $deliveredQuantity = 0;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $confirmedAt = null;
    #[ORM\Column(length: 180, nullable: true)]
    private ?string $confirmedBy = null;

    public function __construct(Facture $invoice, Commande $order)
    {
        $this->invoice = $invoice;
        $this->order = $order;
        $this->quantity = (int) $order->getQte();
        if ($this->quantity < 1) throw new \DomainException('Quantité facturée invalide.');
        if ($order->getStatus() === 'livree') $this->deliveredQuantity = $this->quantity;
    }
    public function getId(): ?int { return $this->id; }
    public function getOrder(): Commande { return $this->order; }
    public function getInvoice(): Facture { return $this->invoice; }
    public function getQuantity(): int { return $this->quantity; }
    public function getDeliveredQuantity(): ?int { return $this->deliveredQuantity; }
    public function getConfirmedAt(): ?\DateTimeImmutable { return $this->confirmedAt; }
    public function getConfirmedBy(): ?string { return $this->confirmedBy; }
    public function confirm(int $quantity, string $actor): void
    {
        if ($quantity < ($this->deliveredQuantity ?? 0) || $quantity > $this->quantity
            || $quantity > (int) $this->order->getQtevalidee()) throw new \DomainException('Les quantités livrées doivent progresser sans dépasser les cartes pointées.');
        if ($quantity === $this->deliveredQuantity) return;
        $this->deliveredQuantity = $quantity;
        $this->confirmedAt = new \DateTimeImmutable();
        $this->confirmedBy = mb_substr($actor, 0, 180);
        if ($quantity === $this->quantity) $this->order->setStatus('livree');
    }
}
