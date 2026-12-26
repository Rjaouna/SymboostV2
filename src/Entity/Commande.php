<?php

namespace App\Entity;

use App\Repository\CommandeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;



#[ORM\HasLifecycleCallbacks]
#[ORM\Entity(repositoryClass: CommandeRepository::class)]
#[ORM\Index(name: 'IDX_FIELD_TOUR_ALLOWANCE', columns: ['user_id', 'field_tour_id', 'type_sim_id'])]
class Commande
{
    // Historical client orders used TTC unit prices. New orders explicitly use HT.
    #[ORM\Column(length: 12, options: ['default' => 'legacy'])]
    private string $priceBasis = 'legacy';

    public function getPriceBasis(): string { return $this->priceBasis; }
    /** Display order amounts before tax, including historical client orders. */
    public function getDisplayHtCents(): int
    {
        if (!$this->requestedItems->isEmpty()) {
            return array_sum($this->requestedItems->map(static fn (CommandeItem $item): int => $item->getHtCents())->toArray());
        }
        if ($this->gift) return (int) round((float) $this->montantHt * 100);
        $amount = (int) round((float) $this->total * 100);
        return $this->priceBasis === 'legacy' && $this->canalVente === self::CANAL_CLIENT
            ? intdiv($amount * 5 + 3, 6) : $amount;
    }
    public function setPriceBasis(string $basis): static
    {
        if (!in_array($basis, ['legacy', 'ht'], true)) throw new \InvalidArgumentException('Base tarifaire invalide.');
        $this->priceBasis = $basis;
        return $this;
    }
    public const CANAL_COMPTOIR = 'comptoir';
    public const CANAL_TERRAIN = 'terrain';
    public const CANAL_CLIENT = 'client';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(options: ['default' => 5])]
    private int $cardsPerBundle = 5;

    public function getCardsPerBundle(): int { return $this->cardsPerBundle; }
    public function getChapelets(): int
    {
        return $this->requestedItems->isEmpty() ? intdiv((int) $this->qte, $this->cardsPerBundle)
            : array_sum($this->requestedItems->map(static fn (CommandeItem $item): int => $item->getChapelets())->toArray());
    }

    #[ORM\Column(length: 14)]
    #[Groups('user_info')]
    private ?string $numero = null;

    #[ORM\Column]
    private ?int $qte = null;

    #[ORM\Column(nullable: true)]
    #[Groups('user_info')]
    private ?int $qtevalidee = null;

    #[ORM\Column(length: 50)]
    #[Groups('user_info')]
    private ?string $total = null;

    #[ORM\Column(length: 50)]
    #[Groups('user_info')]
    private ?string $status = null;

    #[ORM\Column]
    #[Groups('user_info')]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    #[Groups('user_info')]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(length: 50)]
    #[Groups('user_info')]
    private ?string $simType = null;

    #[ORM\ManyToOne(inversedBy: 'commandes')]
    private ?User $user = null;

    #[ORM\Column(length: 50)]
    #[Groups('user_info')]
    private ?string $code_client = null;

    #[ORM\Column(nullable: true)]
    private ?bool $modified = null;

    /**
     * @var Collection<int, LignesCommande>
     */
    #[ORM\OneToMany(targetEntity: LignesCommande::class, mappedBy: 'commande')]
    private Collection $lignesCommandes;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $qteBonusUsed = null;

    #[ORM\ManyToOne(inversedBy: 'commandes')]
    #[ORM\JoinColumn(nullable: true)]
    private ?SimType $TypeSim = null;

    /** @var Collection<int, CommandeItem> */
    #[ORM\OneToMany(targetEntity: CommandeItem::class, mappedBy: 'commande', cascade: ['persist'], orphanRemoval: true)]
    private Collection $requestedItems;

    #[ORM\Column(length: 32, nullable: true, unique: true)]
    private ?string $clientRequestToken = null;

    #[ORM\Column(nullable: true)]
    private ?bool $factured = null;

    #[ORM\Column]
    private ?float $montantHt = null;

    #[Groups('user_info')]
    #[ORM\Column(length: 50, nullable: true)]
    private ?string $soldBy = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?User $fieldSeller = null;

    public function getFieldSeller(): ?User { return $this->fieldSeller; }
    public function setFieldSeller(?User $seller): static { $this->fieldSeller = $seller; return $this; }

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Tournee $fieldTour = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $fieldGift = false;

    #[ORM\Column(nullable: true)]
    private ?int $fieldReferenceCents = null;

    /** Server-calculated price tiers frozen at scan time; never reconstructed for old orders. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $fieldTariff = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $shippingAddressSnapshot = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $fieldCancelledAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?User $fieldCancelledBy = null;

    /** Snapshot of the tariff counter generation used when this sale was scanned. */
    #[ORM\Column(nullable: true)]
    private ?int $fieldCounterGeneration = null;

    public function getShippingAddressSnapshot(): ?array { return $this->shippingAddressSnapshot; }
    public function setShippingAddressSnapshot(array $snapshot): static
    {
        if ($this->shippingAddressSnapshot !== null && $this->shippingAddressSnapshot !== $snapshot) throw new \LogicException('L’adresse d’une commande confirmée est figée.');
        $this->shippingAddressSnapshot = $snapshot;
        return $this;
    }

    public function getFieldTariff(): ?array { return $this->fieldTariff; }
    public function setFieldTariff(?array $tariff): static { $this->fieldTariff = $tariff; return $this; }

    public function getFieldCancelledAt(): ?\DateTimeImmutable { return $this->fieldCancelledAt; }
    public function getFieldCancelledBy(): ?User { return $this->fieldCancelledBy; }
    public function getFieldCounterGeneration(): ?int { return $this->fieldCounterGeneration; }
    public function setFieldCounterGeneration(?int $generation): static { $this->fieldCounterGeneration = $generation; return $this; }

    public function cancelFieldSale(User $actor, ?\DateTimeImmutable $at = null): void
    {
        if (!$this->isVenteTerrain() || $this->isFactured() === true || $this->status !== 'validee') {
            throw new \DomainException('Seule une vente terrain validée et non facturée peut être annulée.');
        }
        if ($this->fieldCancelledAt !== null || $this->status === 'annulee') {
            throw new \DomainException('Cette vente est déjà annulée.');
        }

        $this->status = 'annulee';
        $this->fieldCancelledAt = $at ?? new \DateTimeImmutable();
        $this->fieldCancelledBy = $actor;
    }

    public function getFieldTour(): ?Tournee { return $this->fieldTour; }
    public function setFieldTour(?Tournee $tour): static { $this->fieldTour = $tour; return $this; }
    public function isFieldGift(): bool { return $this->fieldGift; }
    public function setFieldGift(bool $gift): static { $this->fieldGift = $gift; return $this; }
    public function getFieldReferenceCents(): ?int { return $this->fieldReferenceCents; }
    public function setFieldReferenceCents(int $cents): static { $this->fieldReferenceCents = $cents; return $this; }

    #[ORM\Column(length: 20, options: ['default' => self::CANAL_COMPTOIR])]
    private string $canalVente = self::CANAL_COMPTOIR;

    #[ORM\Column(options: ['default' => false])]
    private bool $gift = false;

    public function isGift(): bool { return $this->gift; }
    public function setGift(bool $gift): static { $this->gift = $gift; return $this; }

    public function __construct()
    {
        $this->lignesCommandes = new ArrayCollection();
        $this->requestedItems = new ArrayCollection();
    }

    /** @return Collection<int, CommandeItem> */
    public function getRequestedItems(): Collection { return $this->requestedItems; }
    public function addRequestedItem(CommandeItem $item): void
    {
        if ($item->getCommande() !== $this) { throw new \InvalidArgumentException('Cette ligne appartient à une autre commande.'); }
        if (!$this->requestedItems->contains($item)) { $this->requestedItems->add($item); }
    }
    public function isGrouped(): bool { return $this->requestedItems->count() > 1; }
    public function getClientRequestToken(): ?string { return $this->clientRequestToken; }
    public function setClientRequestToken(?string $token): self { $this->clientRequestToken = $token; return $this; }
    public function getProductSummary(): string
    {
        return $this->requestedItems->isEmpty() ? (string) $this->simType : implode(' + ', $this->requestedItems->map(static fn (CommandeItem $item): string => $item->getTypeName())->toArray());
    }

    /** Requested products, including a fallback for orders created before multi-type ordering. */
    public function getPreparationLines(): array
    {
        if (!$this->requestedItems->isEmpty()) {
            return array_values($this->requestedItems->map(static fn (CommandeItem $item): array => [
                'type' => $item->getSimType(), 'cardsPerBundle' => $item->getCardsPerBundle(), 'quantity' => $item->getQuantity(), 'validated' => $item->getValidatedQuantity(),
                'remaining' => $item->getRemaining(), 'unitPrice' => number_format($item->getUnitPriceCents() / 100, 2, '.', ''),
            ])->toArray());
        }
        return $this->TypeSim === null ? [] : [['type' => $this->TypeSim, 'cardsPerBundle' => $this->cardsPerBundle, 'quantity' => (int) $this->qte,
            'validated' => (int) $this->qtevalidee, 'remaining' => max(0, (int) $this->qte - (int) $this->qtevalidee), 'unitPrice' => $this->TypeSim->getPrix()]];
    }

    public function recordPrepared(SimType $type, int $quantity): void
    {
        if (!in_array($this->status, ['en_attente', 'en_cours'], true)) { throw new \DomainException('Cette commande n’est plus ouverte à la préparation.'); }
        $matched = false;
        foreach ($this->requestedItems as $item) {
            if ($item->getSimType()->getId() === $type->getId()) { $item->prepare($quantity); $matched = true; break; }
        }
        if ($this->requestedItems->isEmpty()) {
            $matched = $this->TypeSim?->getId() === $type->getId() && $quantity > 0 && $quantity <= (int) $this->qte - (int) $this->qtevalidee;
        }
        if (!$matched) { throw new \DomainException('Ce type de SIM n’est pas attendu ou est déjà entièrement préparé.'); }
        $this->qtevalidee = (int) $this->qtevalidee + $quantity;
        $this->status = $this->qtevalidee >= (int) $this->qte ? 'validee' : 'en_cours';
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumero(): ?string
    {
        return $this->numero;
    }

    public function setNumero(string $numero): static
    {
        $this->numero = $numero;

        return $this;
    }

    public function getQte(): ?int
    {
        return $this->qte;
    }

    public function setQte(int $qte): static
    {
        $this->qte = $qte;

        return $this;
    }

    public function getQtevalidee(): ?int
    {
        return $this->qtevalidee;
    }

    public function setQtevalidee(?int $qtevalidee): static
    {
        $this->qtevalidee = $qtevalidee;

        return $this;
    }

    public function getTotal(): ?string
    {
        return $this->total;
    }

    public function setTotal(string $total): static
    {
        $this->total = $total;

        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }
   

    public function getSimType(): ?string
    {
        return $this->simType;
    }

    public function setSimType(string $simType): static
    {
        $this->simType = $simType;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    #[ORM\PrePersist]
    public function onPrePersist()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
        $this->factured = $this->gift ? ($this->factured ?? false) : false;
    }
    #[ORM\PreUpdate]
    public function onPreUpdate()
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getCodeClient(): ?string
    {
        return $this->code_client;
    }

    public function setCodeClient(string $code_client): static
    {
        $this->code_client = $code_client;

        return $this;
    }

    public function isModified(): ?bool
    {
        return $this->modified;
    }

    public function setModified(?bool $modified): static
    {
        $this->modified = $modified;

        return $this;
    }

    /**
     * @return Collection<int, LignesCommande>
     */
    public function getLignesCommandes(): Collection
    {
        return $this->lignesCommandes;
    }

    public function addLignesCommande(LignesCommande $lignesCommande): static
    {
        if (!$this->lignesCommandes->contains($lignesCommande)) {
            $this->lignesCommandes->add($lignesCommande);
            $lignesCommande->setCommande($this);
        }

        return $this;
    }

    public function removeLignesCommande(LignesCommande $lignesCommande): static
    {
        if ($this->lignesCommandes->removeElement($lignesCommande)) {
            // set the owning side to null (unless already changed)
            if ($lignesCommande->getCommande() === $this) {
                $lignesCommande->setCommande(null);
            }
        }

        return $this;
    }

    public function getQteBonusUsed(): ?string
    {
        return $this->qteBonusUsed;
    }

    public function setQteBonusUsed(?string $qteBonusUsed): static
    {
        $this->qteBonusUsed = $qteBonusUsed;

        return $this;
    }

    public function getTypeSim(): ?SimType
    {
        return $this->TypeSim;
    }

    public function setTypeSim(?SimType $TypeSim): static
    {
        if ($this->id === null && $TypeSim !== null) $this->cardsPerBundle = $TypeSim->getCardsPerBundle();
        $this->TypeSim = $TypeSim;

        return $this;
    }

    public function isFactured(): ?bool
    {
        return $this->factured;
    }

    public function setFactured(?bool $factured): static
    {
        $this->factured = $factured;

        return $this;
    }

    public function getMontantHt(): ?float
    {
        return $this->montantHt;
    }

    public function setMontantHt(float $montantHt): static
    {
        $this->montantHt = $montantHt;

        return $this;
    }

    public function getSoldBy(): ?string
    {
        return $this->soldBy;
    }

    public function setSoldBy(?string $soldBy): static
    {
        $this->soldBy = $soldBy;

        return $this;
    }

    public function getCanalVente(): string
    {
        return $this->canalVente;
    }

    public function setCanalVente(string $canalVente): static
    {
        if (!in_array($canalVente, [self::CANAL_COMPTOIR, self::CANAL_TERRAIN, self::CANAL_CLIENT], true)) {
            throw new \InvalidArgumentException('Canal de vente de commande invalide.');
        }

        $this->canalVente = $canalVente;

        return $this;
    }

    public function isVenteTerrain(): bool
    {
        return self::CANAL_TERRAIN === $this->canalVente;
    }

    public function isFacturable(): bool
    {
        return in_array($this->canalVente, [self::CANAL_TERRAIN, self::CANAL_CLIENT], true);
    }
}
