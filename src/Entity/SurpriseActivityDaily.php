<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'surprise_activity_user_day', columns: ['reseller_id', 'day'])]
class SurpriseActivityDaily
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $reseller;
    #[ORM\Column(length: 10)]
    private string $day;
    #[ORM\Column]
    private int $logins = 0;
    #[ORM\Column]
    private int $dashboardVisits = 0;
    #[ORM\Column]
    private \DateTimeImmutable $lastSeenAt;
    public function getId(): ?int { return $this->id; }
    public function getReseller(): User { return $this->reseller; }
    public function getDay(): string { return $this->day; }
    public function getLogins(): int { return $this->logins; }
    public function getDashboardVisits(): int { return $this->dashboardVisits; }
    public function getLastSeenAt(): \DateTimeImmutable { return $this->lastSeenAt; }
}
