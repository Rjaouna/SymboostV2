<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'user_sim_usage_unique', columns: ['user_id', 'sim_type_id'])]
class UserSimUsage
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne(inversedBy: 'simUsages'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private SimType $simType;
    #[ORM\Column(options: ['default' => 5])]
    private int $cardsPerBundle = 5;
    // Signed: exchanging bonus chapelets replenishes the existing order allowance.
    #[ORM\Column]
    private int $used = 0;
    #[ORM\Column]
    private int $bonusChapelets = 0;
    #[ORM\Column(type: 'bigint')]
    // DBAL 3 hydrates BIGINT as strings; keep reads free of artificial change sets.
    private string $bonusTtcCents = '0';

    public function __construct(User $user, SimType $type) { $this->user = $user; $this->simType = $type; $this->cardsPerBundle = $type->getCardsPerBundle(); }
    public function getCardsPerBundle(): int { return $this->cardsPerBundle; }
    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getSimType(): SimType { return $this->simType; }
    public function getUsed(): int { return $this->used; }
    public function setUsed(int $value): self { $this->used = $value; return $this; }
    public function consume(int $quantity): void
    {
        if ($quantity < 1 || $quantity > 10000) throw new \InvalidArgumentException('Quantité de chapelets invalide.');
        $this->synchronizeEmptyFormat();
        $this->used += $quantity;
    }
    public function redeem(int $quantity, int $ttcCents): void
    {
        if ($quantity < 1 || $quantity > 10000 || $ttcCents < 0) throw new \InvalidArgumentException('Échange de bonus invalide.');
        $this->synchronizeEmptyFormat();
        $this->used -= $quantity;
        $this->bonusChapelets += $quantity;
        $this->bonusTtcCents = (string) ((int) $this->bonusTtcCents + $ttcCents);
    }
    public function getBonusChapelets(): int { return $this->bonusChapelets; }
    public function getBonusTtcCents(): int { return (int) $this->bonusTtcCents; }
    public function clearBonus(): void { $this->bonusChapelets = 0; $this->bonusTtcCents = '0'; }
    private function synchronizeEmptyFormat(): void
    {
        $size = $this->simType->getCardsPerBundle();
        if ($this->used === 0 && $this->bonusChapelets === 0 && $this->getBonusTtcCents() === 0) $this->cardsPerBundle = $size;
        elseif ($this->cardsPerBundle !== $size) throw new \DomainException('Le conditionnement de ce compteur ne correspond plus au type de carte.');
    }
}
