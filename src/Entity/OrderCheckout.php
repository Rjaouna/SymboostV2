<?php

namespace App\Entity;

use Doctrine\Common\Collections\{ArrayCollection, Collection};
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Index(name: 'checkout_user_status', columns: ['user_id', 'status'])]
class OrderCheckout
{
    #[ORM\Id, ORM\Column(length: 32)]
    private string $id;
    #[ORM\Column(length: 32, unique: true)]
    private string $draft;
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $user;
    #[ORM\Column(length: 16)]
    private string $status = 'pending';
    #[ORM\Column]
    private int $amountCents;
    #[ORM\Column(length: 12, options: ['default' => 'legacy'])]
    private string $priceBasis = 'legacy';
    #[ORM\Column]
    private bool $liveMode;
    #[ORM\Column(length: 16, options: ['default' => 'hosted_page'])]
    private string $uiMode = 'hosted_page';
    #[ORM\Column(length: 180, nullable: true)]
    private ?string $customerEmail = null;
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $shippingAddressSnapshot = null;
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;
    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;
    #[ORM\Column(length: 255, nullable: true, unique: true)]
    private ?string $sessionId = null;
    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $sessionUrl = null;
    #[ORM\Column(length: 255, nullable: true, unique: true)]
    private ?string $paymentIntentId = null;
    #[ORM\OneToOne, ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Commande $order = null;
    #[ORM\OneToOne, ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Facture $invoice = null;
    /** @var Collection<int, OrderCheckoutItem> */
    #[ORM\OneToMany(mappedBy: 'checkout', targetEntity: OrderCheckoutItem::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $items;

    public function __construct(User $user, string $draft, array $lines, bool $liveMode, string $uiMode = 'hosted_page', ?array $shippingAddressSnapshot = null)
    {
        if (!in_array($uiMode, ['hosted_page', 'embedded_page', 'embedded_card', 'elements_card'], true)) throw new \InvalidArgumentException('Mode de paiement invalide.');
        $this->uiMode = $uiMode;
        $this->shippingAddressSnapshot = $shippingAddressSnapshot;
        if ($this->isCardOnly()) $this->customerEmail = $user->getEmail();
        $this->id = bin2hex(random_bytes(16));
        $this->user = $user;
        $this->draft = $draft;
        $this->liveMode = $liveMode;
        $this->createdAt = new \DateTimeImmutable();
        $this->expiresAt = $this->createdAt->modify('+1 hour');
        $this->items = new ArrayCollection();
        $this->priceBasis = 'ht';
        $this->amountCents = array_sum(array_map(static fn (array $line): int =>
            $line['totalCents'] + intdiv($line['totalCents'] + 2, 5), $lines));
        foreach ($lines as $line) $this->items->add(new OrderCheckoutItem($this, $line));
    }
    public function getId(): string { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getStatus(): string { return $this->status; }
    public function getAmountCents(): int { return $this->amountCents; }
    public function getPriceBasis(): string { return $this->priceBasis; }
    public function getSubtotalHtCents(): int
    {
        return array_sum($this->items->map(fn (OrderCheckoutItem $item): int =>
            $this->priceBasis === 'ht' ? $item->line()['totalCents'] : intdiv($item->line()['totalCents'] * 5 + 3, 6)
        )->toArray());
    }
    public function isLiveMode(): bool { return $this->liveMode; }
    public function getUiMode(): string { return $this->uiMode; }
    public function isEmbedded(): bool { return in_array($this->uiMode, ['embedded_page', 'embedded_card', 'elements_card'], true); }
    public function isCardOnly(): bool { return in_array($this->uiMode, ['embedded_card', 'elements_card'], true); }
    public function usesElements(): bool { return $this->uiMode === 'elements_card'; }
    public function getCustomerEmail(): ?string { return $this->customerEmail; }
    public function getShippingAddressSnapshot(): ?array { return $this->shippingAddressSnapshot; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getExpiresAt(): \DateTimeImmutable { return $this->expiresAt; }
    public function getSessionId(): ?string { return $this->sessionId; }
    public function getSessionUrl(): ?string { return $this->sessionUrl; }
    public function getOrder(): ?Commande { return $this->order; }
    public function getInvoice(): ?Facture { return $this->invoice; }
    public function getItems(): Collection { return $this->items; }
    public function getQuantities(): array
    {
        $quantities = [];
        foreach ($this->items as $item) $quantities[$item->getSimType()->getId()] = $item->getQuantity();
        return $quantities;
    }
    public function attachSession(string $id, ?string $url): void
    {
        if ($this->sessionId !== null && $this->sessionId !== $id) throw new \DomainException('Session de paiement incohérente.');
        $this->sessionId = $id;
        $this->sessionUrl = $url;
    }
    public function expire(): void { if ($this->status === 'pending') $this->status = 'expired'; }
    public function confirm(Commande $order, Facture $invoice, ?string $intent): void
    {
        $this->order = $order;
        $this->invoice = $invoice;
        $this->paymentIntentId = $intent;
        $this->status = 'paid';
    }
}
