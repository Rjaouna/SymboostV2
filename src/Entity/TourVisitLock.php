<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Transaction mutex, separate from the tour row read by stock scanners. */
#[ORM\Entity]
class TourVisitLock
{
    #[ORM\Id, ORM\Column]
    private int $id;
}
