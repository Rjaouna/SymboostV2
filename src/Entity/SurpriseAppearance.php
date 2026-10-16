<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'surprise_appearance_slot', columns: ['campaign_id', 'reseller_id', 'day', 'schedule_version', 'slot_number'])]
class SurpriseAppearance
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private SurpriseCampaign $campaign;
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $reseller;
    #[ORM\Column(length: 10)]
    private string $day;
    #[ORM\Column]
    private int $scheduleVersion;
    #[ORM\Column]
    private int $slotNumber;
    #[ORM\Column]
    private \DateTimeImmutable $startsAt;
    #[ORM\Column]
    private \DateTimeImmutable $endsAt;
    #[ORM\Column]
    private \DateTimeImmutable $claimUntil;
    #[ORM\Column]
    private \DateTimeImmutable $firstSeenAt;

    public function __construct(SurpriseCampaign $campaign, User $reseller, string $day, int $slotNumber, \DateTimeImmutable $start, \DateTimeImmutable $end, \DateTimeImmutable $claimUntil, \DateTimeImmutable $now)
    {
        $this->campaign = $campaign;
        $this->reseller = $reseller;
        $this->day = $day;
        $this->scheduleVersion = $campaign->getScheduleVersion();
        $this->slotNumber = $slotNumber;
        $this->startsAt = $start;
        $this->endsAt = $end;
        $this->claimUntil = $claimUntil;
        $this->firstSeenAt = $now;
    }

    public function getId(): ?int { return $this->id; }
    public function getCampaign(): SurpriseCampaign { return $this->campaign; }
    public function getReseller(): User { return $this->reseller; }
    public function getDay(): string { return $this->day; }
    public function getScheduleVersion(): int { return $this->scheduleVersion; }
    public function getSlotNumber(): int { return $this->slotNumber; }
    public function getStartsAt(): \DateTimeImmutable { return $this->startsAt; }
    public function getEndsAt(): \DateTimeImmutable { return $this->endsAt; }
    public function getClaimUntil(): \DateTimeImmutable { return $this->claimUntil; }
    public function getFirstSeenAt(): \DateTimeImmutable { return $this->firstSeenAt; }
}
