<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class EmailTemplate
{
    #[ORM\Id, ORM\Column(name: '`key`', length: 80)]
    public string $key;
    #[ORM\Column(length: 180)]
    public string $name;
    #[ORM\Column(length: 100)]
    public string $category;
    #[ORM\Column(length: 255)]
    public string $description;
    #[ORM\Column(type: 'json')]
    public array $variables;
    #[ORM\Column]
    public \DateTimeImmutable $createdAt;
    #[ORM\Column(type: 'json')]
    public array $original;
    #[ORM\Column(type: 'json', nullable: true)]
    public ?array $draft = null;
    #[ORM\Column(type: 'json', nullable: true)]
    public ?array $published = null;
    #[ORM\Column(type: 'json')]
    public array $versions = [];
    #[ORM\Column]
    public int $version = 0;
    #[ORM\Column]
    public \DateTimeImmutable $updatedAt;
    #[ORM\Column(length: 180, nullable: true)]
    public ?string $author = null;

    public function __construct(string $key, array $original)
    {
        $this->key = $key;
        $definition = \App\Email\EmailCatalog::get($key);
        [$this->name, $this->category, $this->description] = $definition;
        $this->variables = $definition[4];
        $this->original = $original;
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
    }

    public function save(array $content, string $author, bool $publish): void
    {
        $this->draft = $content;
        $this->author = $author;
        $this->updatedAt = new \DateTimeImmutable();
        if ($publish) {
            $this->published = $content;
            $this->versions[] = ['version' => ++$this->version, 'content' => $content, 'author' => $author, 'date' => $this->updatedAt->format(DATE_ATOM)];
        }
    }

    public function restoreOriginal(string $author): void
    {
        $this->draft = $this->original;
        $this->published = null;
        $this->author = $author;
        $this->updatedAt = new \DateTimeImmutable();
        $this->versions[] = ['version' => ++$this->version, 'content' => $this->original, 'author' => $author, 'date' => $this->updatedAt->format(DATE_ATOM), 'original' => true];
    }
}
