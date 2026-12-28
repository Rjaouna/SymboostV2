<?php

namespace App\Entity;

use App\Repository\SimTypeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\HasLifecycleCallbacks]
#[ORM\Entity(repositoryClass: SimTypeRepository::class)]
#[ORM\UniqueConstraint(name: 'sim_type_code_unique', columns: ['code'])]
class SimType
{
    #[ORM\Column(options: ['default' => 0])]
    private int $displayPosition = 0;

    public function getDisplayPosition(): int { return $this->displayPosition; }
    public function setDisplayPosition(int $position): self { $this->displayPosition = $position; return $this; }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $operator = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?ChapeletCodeFormat $chapeletCodeFormat = null;

    public function getChapeletCodeFormat(): ?ChapeletCodeFormat { return $this->chapeletCodeFormat; }
    public function setChapeletCodeFormat(?ChapeletCodeFormat $format): self { $this->chapeletCodeFormat = $format; return $this; }

    #[ORM\Column(options: ['default' => 5])]
    private int $cardsPerBundle = 5;

    public function getOperator(): ?string { return $this->chapeletCodeFormat?->getNom() ?? $this->operator; }
    public function setOperator(?string $value): self
    {
        $value = $value === null ? null : trim($value);
        if ($value !== null && mb_strlen($value) > 80) throw new \InvalidArgumentException('Le nom de l’opérateur est trop long.');
        $this->operator = $value === '' ? null : $value;
        return $this;
    }
    public function getCardsPerBundle(): int { return $this->cardsPerBundle; }
    public function setCardsPerBundle(int $value): self
    {
        if ($value < 1 || $value > 1000) throw new \InvalidArgumentException('Un chapelet doit contenir entre 1 et 1 000 cartes SIM.');
        $this->cardsPerBundle = $value;
        return $this;
    }

    #[ORM\Column(options: ['default' => false])]
    private bool $giftOnly = false;

    #[ORM\OneToMany(targetEntity: SimTypeQuota::class, mappedBy: 'simType', cascade: ['persist'], orphanRemoval: true)]
    private Collection $quotaLimits;

    public function isGiftOnly(): bool { return $this->giftOnly; }
    public function setGiftOnly(bool $value): self { $this->giftOnly = $value; return $this; }
    public function getQuotaLimits(): Collection { return $this->quotaLimits; }
    /** @return list<SimTypeQuota> */
    public function getOrderedQuotaLimits(): array
    {
        $limits = $this->quotaLimits->toArray();
        usort($limits, static fn (SimTypeQuota $a, SimTypeQuota $b): int => [$a->getQuota()->getDisplayOrder(), mb_strtolower($a->getQuota()->getNom())]
            <=> [$b->getQuota()->getDisplayOrder(), mb_strtolower($b->getQuota()->getNom())]);
        return $limits;
    }
    public function limitFor(?Quota $quota): ?SimTypeQuota
    {
        if ($quota === null) return null;
        foreach ($this->quotaLimits as $limit) {
            $candidate = $limit->getQuota();
            if ($candidate === $quota || ($quota->getId() !== null && $candidate->getId() === $quota->getId())) return $limit;
        }
        return null;
    }
    public function setQuotaLimit(Quota $quota, int $chapelets): self
    {
        $limit = $this->limitFor($quota);
        if ($limit === null) {
            $limit = new SimTypeQuota($quota, $this, $chapelets);
            $this->quotaLimits->add($limit);
            $quota->addTypeLimit($limit);
        } else $limit->setChapelets($chapelets);
        return $this;
    }

    #[ORM\Column(length: 50)]
    private ?string $nom = null;

    #[ORM\Column(length: 50)]
    private ?string $code = null;

    #[ORM\Column(length: 50)]
    private ?string $prix = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $imageFilename = null;

    public function getImageFilename(): ?string { return $this->imageFilename; }
    public function setImageFilename(?string $filename): static { $this->imageFilename = $filename; return $this; }

    /**
     * @var Collection<int, CarteSim>
     */
    #[ORM\OneToMany(targetEntity: CarteSim::class, mappedBy: 'type')]
    private Collection $carteSims;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $updatedAt = null;

    /**
     * @var Collection<int, LignesCommande>
     */
    #[ORM\OneToMany(targetEntity: LignesCommande::class, mappedBy: 'typeSim')]
    private Collection $lignesCommandes;

    /**
     * @var Collection<int, PendingSimCards>
     */
    #[ORM\OneToMany(targetEntity: PendingSimCards::class, mappedBy: 'type')]
    private Collection $pendingSimCards;

    /**
     * @var Collection<int, Chapelet>
     */
    #[ORM\OneToMany(targetEntity: Chapelet::class, mappedBy: 'typeCartes')]
    private Collection $chapelets;

    /**
     * @var Collection<int, Commande>
     */
    #[ORM\OneToMany(targetEntity: Commande::class, mappedBy: 'TypeSim')]
    private Collection $commandes;

    #[ORM\Column(nullable: true)]
    private ?int $quotaSimOffertes = null;

    public function __construct()
    {
        $this->carteSims = new ArrayCollection();
        $this->quotaLimits = new ArrayCollection();
        $this->lignesCommandes = new ArrayCollection();
        $this->pendingSimCards = new ArrayCollection();
        $this->chapelets = new ArrayCollection();
        $this->commandes = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        if ($this->id !== null && $this->code !== null && $this->code !== $code) throw new \LogicException('Le code interne d’un type existant est immuable.');
        $this->code = $code;

        return $this;
    }

    public function getPrix(): ?string
    {
        return $this->prix;
    }

    public function setPrix(string $prix): static
    {
        $this->prix = $prix;

        return $this;
    }

    /**
     * @return Collection<int, CarteSim>
     */
    public function getCarteSims(): Collection
    {
        return $this->carteSims;
    }

    public function addCarteSim(CarteSim $carteSim): static
    {
        if (!$this->carteSims->contains($carteSim)) {
            $this->carteSims->add($carteSim);
            $carteSim->setType($this);
        }

        return $this;
    }

    public function removeCarteSim(CarteSim $carteSim): static
    {
        if ($this->carteSims->removeElement($carteSim)) {
            // set the owning side to null (unless already changed)
            if ($carteSim->getType() === $this) {
                $carteSim->setType(null);
            }
        }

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
    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->code ??= 'SIM-'.strtoupper(bin2hex(random_bytes(16)));
        $now = new \DateTimeImmutable();

        $this->createdAt ??= $now;
        $this->updatedAt ??= $now;
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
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
            $lignesCommande->setTypeSim($this);
        }

        return $this;
    }

    public function removeLignesCommande(LignesCommande $lignesCommande): static
    {
        if ($this->lignesCommandes->removeElement($lignesCommande)) {
            // set the owning side to null (unless already changed)
            if ($lignesCommande->getTypeSim() === $this) {
                $lignesCommande->setTypeSim(null);
            }
        }

        return $this;
    }

    public function __toString()
    {
        return $this->nom;
    }

    /**
     * @return Collection<int, PendingSimCards>
     */
    public function getPendingSimCards(): Collection
    {
        return $this->pendingSimCards;
    }

    public function addPendingSimCard(PendingSimCards $pendingSimCard): static
    {
        if (!$this->pendingSimCards->contains($pendingSimCard)) {
            $this->pendingSimCards->add($pendingSimCard);
            $pendingSimCard->setType($this);
        }

        return $this;
    }

    public function removePendingSimCard(PendingSimCards $pendingSimCard): static
    {
        if ($this->pendingSimCards->removeElement($pendingSimCard)) {
            // set the owning side to null (unless already changed)
            if ($pendingSimCard->getType() === $this) {
                $pendingSimCard->setType(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Chapelet>
     */
    public function getChapelets(): Collection
    {
        return $this->chapelets;
    }

    public function addChapelet(Chapelet $chapelet): static
    {
        if (!$this->chapelets->contains($chapelet)) {
            $this->chapelets->add($chapelet);
            $chapelet->setTypeCartes($this);
        }

        return $this;
    }

    public function removeChapelet(Chapelet $chapelet): static
    {
        if ($this->chapelets->removeElement($chapelet)) {
            // set the owning side to null (unless already changed)
            if ($chapelet->getTypeCartes() === $this) {
                $chapelet->setTypeCartes(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Commande>
     */
    public function getCommandes(): Collection
    {
        return $this->commandes;
    }

    public function addCommande(Commande $commande): static
    {
        if (!$this->commandes->contains($commande)) {
            $this->commandes->add($commande);
            $commande->setTypeSim($this);
        }

        return $this;
    }

    public function removeCommande(Commande $commande): static
    {
        if ($this->commandes->removeElement($commande)) {
            // set the owning side to null (unless already changed)
            if ($commande->getTypeSim() === $this) {
                $commande->setTypeSim(null);
            }
        }

        return $this;
    }

    public function getQuotaSimOffertes(): ?int
    {
        return $this->quotaSimOffertes;
    }

    public function setQuotaSimOffertes(?int $quotaSimOffertes): static
    {
        $this->quotaSimOffertes = $quotaSimOffertes;

        return $this;
    }
    
}
