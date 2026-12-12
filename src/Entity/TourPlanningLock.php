<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Serializes tour generation and administrative closures across requests. */
#[ORM\Entity]
class TourPlanningLock
{
    #[ORM\Id, ORM\Column]
    private int $id;
}
