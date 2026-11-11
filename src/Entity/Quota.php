<?php

namespace App\Entity;

use App\Repository\QuotaRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

#[ORM\HasLifecycleCallbacks]
#[ORM\Entity(repositoryClass: QuotaRepository::class)]
class Quota
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'decimal', precision: 5, scale: 2, options: ['default' => '0.00'])]
    private string $discountPercentage = '0.00';

    #[ORM\OneToMany(targetEntity: SimTypeQuota::class, mappedBy: 'quota', cascade: ['persist'], orphanRemoval: true)]
    private Collection $typeLimits;

    public function getDiscountPercentage(): string { return $this->discountPercentage; }
    public function getDiscountBasisPoints(): int { return (int) round((float) $this->discountPercentage * 100); }
    public function setDiscountPercentage(string $value): self
    {
        $value = str_replace(',', '.', trim($value));
        if (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $value) || (float) $value > 100) throw new \InvalidArgumentException('La réduction doit être comprise entre 0 et 100 %.');
        $this->discountPercentage = number_format((float) $value, 2, '.', '');
        return $this;
    }
    public function getTypeLimits(): Collection { return $this->typeLimits; }
    public function addTypeLimit(SimTypeQuota $limit): void { if (!$this->typeLimits->contains($limit)) $this->typeLimits->add($limit); }

    #[ORM\Column(length: 50)]
    #[Groups('user_info')]
    private ?string $nom = null;

    #[ORM\Column(length: 50)]
    #[Groups('user_info')]
    private ?string $sim5Quota = '0';

    #[ORM\Column(length: 50)]
    #[Groups('user_info')]
    private ?string $sim10Quota = '0';

    #[ORM\Column(length: 50)]
    #[Groups('user_info')]
    private ?string $sim15Quota = '0';

    #[ORM\Column(length: 50)]
    #[Groups('user_info')]
    private ?string $sim20Quota = '0';

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $updatedAt = null;

    /**
     * @var Collection<int, User>
     */
    #[ORM\OneToMany(targetEntity: User::class, mappedBy: 'quotas')]
    private Collection $users;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $code = null;

    public function __construct()
    {
        $this->users = new ArrayCollection();
        $this->typeLimits = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom === null ? null : self::canonicalName($this->nom);
    }

    public function setNom(string $nom): static
    {
        $this->nom = self::canonicalName($nom);

        return $this;
    }

    public function getSim5Quota(): ?string
    {
        return $this->sim5Quota;
    }

    public function getDisplayOrder(): int
    {
        $position = array_search($this->getNom(), ['Starter', 'Advanced', 'Premium', 'Supreme'], true);
        return $position === false ? 4 : $position;
    }

    private static function canonicalName(string $name): string
    {
        return match (mb_strtolower(trim($name))) {
            'starter', 'débutant', 'debutant' => 'Starter',
            'advanced', 'avancé', 'avance' => 'Advanced',
            'premium' => 'Premium',
            'supreme', 'suprême' => 'Supreme',
            default => $name,
        };
    }

    public function setSim5Quota(string $sim5Quota): static
    {
        $this->sim5Quota = $sim5Quota;

        return $this;
    }

    public function getSim10Quota(): ?string
    {
        return $this->sim10Quota;
    }

    public function setSim10Quota(string $sim10Quota): static
    {
        $this->sim10Quota = $sim10Quota;

        return $this;
    }

    public function getSim15Quota(): ?string
    {
        return $this->sim15Quota;
    }

    public function setSim15Quota(string $sim15Quota): static
    {
        $this->sim15Quota = $sim15Quota;

        return $this;
    }

    public function getSim20Quota(): ?string
    {
        return $this->sim20Quota;
    }

    public function setSim20Quota(string $sim20Quota): static
    {
        $this->sim20Quota = $sim20Quota;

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
    public function onPrePersist()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();

    }
    #[ORM\PreUpdate]
    public function onPreUpdate()
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * @return Collection<int, User>
     */
    public function getUsers(): Collection
    {
        return $this->users;
    }

    public function addUser(User $user): static
    {
        if (!$this->users->contains($user)) {
            $this->users->add($user);
            $user->setQuotas($this);
        }

        return $this;
    }

    public function removeUser(User $user): static
    {
        if ($this->users->removeElement($user)) {
            // set the owning side to null (unless already changed)
            if ($user->getQuotas() === $this) {
                $user->setQuotas(null);
            }
        }

        return $this;
    }

    public function __toString()
    {
        return $this->nom;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = $code;

        return $this;
    }
}
