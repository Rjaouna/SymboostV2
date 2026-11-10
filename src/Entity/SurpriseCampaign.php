<?php

namespace App\Entity;

use App\Repository\SurpriseCampaignRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SurpriseCampaignRepository::class)]
#[ORM\Index(columns: ['status', 'starts_at', 'ends_at'], name: 'surprise_campaign_period')]
class SurpriseCampaign
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 160)]
    private string $name = '';
    #[ORM\Column(length: 20)]
    private string $status = 'draft';
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?SimType $simType = null;
    #[ORM\Column]
    private int $quantity = 1;
    #[ORM\Column(options: ['default' => 5])]
    private int $cardsPerBundle = 5;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $startsAt = null;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $endsAt = null;
    #[ORM\Column(length: 5)]
    private string $dailyStart = '08:00';
    #[ORM\Column(length: 5)]
    private string $dailyEnd = '18:00';
    #[ORM\Column(length: 64)]
    private string $timezone = 'Europe/Paris';
    #[ORM\Column]
    private int $appearancesPerDay = 3;
    #[ORM\Column]
    private int $displayMinutes = 10;
    #[ORM\Column]
    private int $claimMinutes = 5;
    #[ORM\Column]
    private int $maxWinners = 3;
    #[ORM\Column]
    private int $maxWinsPerReseller = 1;
    #[ORM\Column]
    private int $winsCount = 0;
    #[ORM\Column(length: 20)]
    private string $audience = 'selected';
    /** @var Collection<int, User> */
    #[ORM\ManyToMany(targetEntity: User::class)]
    #[ORM\JoinTable(name: 'surprise_campaign_reseller')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
    private Collection $resellers;
    #[ORM\Column(length: 64)]
    private string $randomSeed;
    #[ORM\Column]
    private int $scheduleVersion = 1;
    #[ORM\Column(nullable: true)]
    private ?int $unitPriceCents = null;
    #[ORM\Column]
    private int $completedStep = 0;
    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $revision = 1;
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;
    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->resellers = new ArrayCollection();
        $this->randomSeed = bin2hex(random_bytes(32));
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function setName(string $value): self { $this->name = $value; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $value): self { $this->status = $value; return $this; }
    public function getSimType(): ?SimType { return $this->simType; }
    public function setSimType(?SimType $value): self
    {
        if ($value !== null && ($this->simType === null || $this->simType !== $value && ($this->simType->getId() === null || $this->simType->getId() !== $value->getId()))) $this->cardsPerBundle = $value->getCardsPerBundle();
        $this->simType = $value;
        return $this;
    }
    public function getCardsPerBundle(): int { return $this->cardsPerBundle; }
    public function getQuantity(): int { return $this->quantity; }
    public function getSimQuantity(): int { return $this->quantity * $this->cardsPerBundle; }
    public function setQuantity(int $value): self { $this->quantity = $value; return $this; }
    public function getStartsAt(): ?\DateTimeImmutable { return $this->startsAt; }
    public function setStartsAt(?\DateTimeImmutable $value): self { $this->startsAt = $value; return $this; }
    public function getEndsAt(): ?\DateTimeImmutable { return $this->endsAt; }
    public function setEndsAt(?\DateTimeImmutable $value): self { $this->endsAt = $value; return $this; }
    public function getDailyStart(): string { return $this->dailyStart; }
    public function setDailyStart(string $value): self { $this->dailyStart = $value; return $this; }
    public function getDailyEnd(): string { return $this->dailyEnd; }
    public function setDailyEnd(string $value): self { $this->dailyEnd = $value; return $this; }
    public function getTimezone(): string { return $this->timezone; }
    public function getAppearancesPerDay(): int { return $this->appearancesPerDay; }
    public function setAppearancesPerDay(int $value): self { $this->appearancesPerDay = $value; return $this; }
    public function getDisplayMinutes(): int { return $this->displayMinutes; }
    public function setDisplayMinutes(int $value): self { $this->displayMinutes = $value; return $this; }
    public function getClaimMinutes(): int { return $this->claimMinutes; }
    public function setClaimMinutes(int $value): self { $this->claimMinutes = $value; return $this; }
    public function getMaxWinners(): int { return $this->maxWinners; }
    public function setMaxWinners(int $value): self { $this->maxWinners = $value; return $this; }
    public function getMaxWinsPerReseller(): int { return $this->maxWinsPerReseller; }
    public function setMaxWinsPerReseller(int $value): self { $this->maxWinsPerReseller = $value; return $this; }
    public function getWinsCount(): int { return $this->winsCount; }
    public function recordWin(): void { ++$this->winsCount; }
    public function getRemainingGifts(): int { return max(0, $this->maxWinners - $this->winsCount); }
    public function getAudience(): string { return $this->audience; }
    public function setAudience(string $value): self { $this->audience = $value; return $this; }
    /** @return Collection<int, User> */
    public function getResellers(): Collection { return $this->resellers; }
    /** @param list<User> $resellers */
    public function setResellers(array $resellers): self { $this->resellers = new ArrayCollection($resellers); return $this; }
    public function getRandomSeed(): string { return $this->randomSeed; }
    public function getScheduleVersion(): int { return $this->scheduleVersion; }
    public function renewSchedule(): void { ++$this->scheduleVersion; }
    public function getUnitPriceCents(): ?int { return $this->unitPriceCents; }
    public function setUnitPriceCents(?int $value): self { $this->unitPriceCents = $value; return $this; }
    public function getCompletedStep(): int { return $this->completedStep; }
    public function getRevision(): int { return $this->revision; }
    public function setCompletedStep(int $value): self { $this->completedStep = $value; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
    public function touch(): void { $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC')); }

    public function effectiveStatus(?\DateTimeImmutable $now = null): string
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if (in_array($this->status, ['draft', 'ended', 'exhausted'], true)) {
            return $this->status;
        }
        if ($this->endsAt !== null && $now >= $this->endsAt) {
            return 'ended';
        }
        if ($this->status === 'paused') {
            return 'paused';
        }
        return $this->startsAt !== null && $now < $this->startsAt ? 'scheduled' : 'active';
    }
}
