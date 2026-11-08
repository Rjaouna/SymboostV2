<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'quota_sim_type_unique', columns: ['quota_id', 'sim_type_id'])]
class SimTypeQuota
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne(inversedBy: 'typeLimits'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Quota $quota;
    #[ORM\ManyToOne(inversedBy: 'quotaLimits'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SimType $simType;
    #[ORM\Column]
    private int $chapelets;

    public function __construct(Quota $quota, SimType $type, int $chapelets)
    {
        $this->quota = $quota;
        $this->simType = $type;
        $this->setChapelets($chapelets);
    }
    public function getId(): ?int { return $this->id; }
    public function getQuota(): Quota { return $this->quota; }
    public function getSimType(): SimType { return $this->simType; }
    public function getChapelets(): int { return $this->chapelets; }
    public function setChapelets(int $value): void
    {
        if ($value < 0 || $value > 1000000) throw new \InvalidArgumentException('Le quota doit être compris entre 0 et 1 000 000 chapelets.');
        $this->chapelets = $value;
    }
}
