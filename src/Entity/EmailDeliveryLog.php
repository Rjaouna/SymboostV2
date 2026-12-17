<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class EmailDeliveryLog
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\Column(length: 80)]
    public string $templateKey;
    #[ORM\Column(length: 254)]
    public string $recipient;
    #[ORM\Column(length: 255)]
    public string $subject;
    #[ORM\Column]
    public int $version;
    #[ORM\Column(length: 30)]
    public string $status;
    #[ORM\Column(length: 255, nullable: true)]
    public ?string $error = null;
    #[ORM\Column]
    public bool $fallback = false;
    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    public function __construct() { $this->createdAt = new \DateTimeImmutable(); }
}
