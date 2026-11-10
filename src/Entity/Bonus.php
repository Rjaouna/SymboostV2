<?php

namespace App\Entity;

use App\Repository\BonusRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\HasLifecycleCallbacks]
#[ORM\Entity(repositoryClass: BonusRepository::class)]
class Bonus
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50)]
    private ?string $valeur = null;

    #[ORM\Column(length: 255)]
    private ?string $motif = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\ManyToOne(inversedBy: 'bonuses')]
    private ?User $user = null;

    #[ORM\Column(nullable: true)]
    private ?bool $used = null;

    // Null denotes an old attribution whose individual consumption is not known.
    #[ORM\Column(nullable: true)]
    private ?int $consumedCents = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\ManyToOne, ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $cancelledBy = null;

    public function getConsumedCents(): ?int { return $this->consumedCents; }
    public function getCancelledAt(): ?\DateTimeImmutable { return $this->cancelledAt; }
    public function getCancelledBy(): ?User { return $this->cancelledBy; }
    public function getAmountCents(): ?int
    {
        $value = str_replace(',', '.', trim((string) $this->valeur));
        return preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $value) ? (int) round((float) $value * 100) : null;
    }
    public function getRemainingCents(): ?int
    {
        if ($this->cancelledAt !== null) return 0;
        return $this->consumedCents === null || $this->getAmountCents() === null ? null : max(0, $this->getAmountCents() - $this->consumedCents);
    }
    public function startConsumptionTracking(): void
    {
        if ($this->id !== null) throw new \LogicException('Le suivi d’une ancienne attribution ne peut pas être reconstitué automatiquement.');
        $this->consumedCents = 0;
        $this->used = false;
    }
    public function consume(int $cents): void
    {
        if ($this->cancelledAt !== null || $this->consumedCents === null || $cents < 1 || $cents > $this->getRemainingCents()) throw new \DomainException('La consommation de ce bonus est invalide.');
        $this->consumedCents += $cents;
        $this->used = true;
    }
    public function getCancellationReason(): ?string
    {
        if ($this->cancelledAt !== null) return 'Ce bonus est déjà annulé.';
        if ($this->used || ($this->consumedCents ?? 0) > 0) return 'Ce bonus a déjà été utilisé, même partiellement : annulation impossible.';
        if ($this->consumedCents === null) return 'Ancien bonus sans suivi individuel de consommation : annulation non vérifiable.';
        if ($this->user === null || ($this->getAmountCents() ?? 0) < 1) return 'Cette attribution doit être vérifiée.';
        $balance = str_replace(',', '.', (string) $this->user->getTotalBonus());
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $balance) || (int) round((float) $balance * 100) < $this->getAmountCents()) return 'Le solde disponible ne permet plus l’annulation de ce bonus.';
        return null;
    }
    public function canBeCancelled(): bool { return $this->getCancellationReason() === null; }
    public function cancel(?User $actor, \DateTimeImmutable $at): void
    {
        if ($reason = $this->getCancellationReason()) throw new \DomainException($reason);
        $this->cancelledAt = $at;
        $this->cancelledBy = $actor;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getValeur(): ?string
    {
        return $this->valeur;
    }

    public function setValeur(string $valeur): static
    {
        $this->valeur = $valeur;

        return $this;
    }

    public function getmotif(): ?string
    {
        return $this->motif;
    }

    public function setmotif(string $motif): static
    {
        $this->motif = $motif;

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

    #[ORM\PrePersist]
    public function onPrePersist()
    {
        $this->createdAt = new \DateTimeImmutable();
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

    public function isUsed(): ?bool
    {
        return $this->used;
    }

    public function setUsed(?bool $used): static
    {
        $this->used = $used;

        return $this;
    }
}
