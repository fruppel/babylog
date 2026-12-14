<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DiaperChangeRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A diaper change: wet, dirty, both, or neither (a dry change still counts as a change).
 *
 * Two flags rather than one kind, because "both" is the two of them and every count the app makes
 * ("wet diapers today") wants to include it.
 */
#[ORM\Entity(repositoryClass: DiaperChangeRepository::class)]
#[ORM\Index(columns: ['baby_id', 'changed_at'])]
class DiaperChange
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Baby $baby;

    #[ORM\Column]
    private \DateTimeImmutable $changedAt;

    #[ORM\Column]
    private bool $wet;

    #[ORM\Column]
    private bool $dirty;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $note = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $createdBy;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Baby $baby, \DateTimeImmutable $changedAt, bool $wet, bool $dirty, ?User $createdBy)
    {
        $this->baby = $baby;
        $this->changedAt = $changedAt;
        $this->wet = $wet;
        $this->dirty = $dirty;
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBaby(): Baby
    {
        return $this->baby;
    }

    public function getChangedAt(): \DateTimeImmutable
    {
        return $this->changedAt;
    }

    public function setChangedAt(\DateTimeImmutable $changedAt): static
    {
        $this->changedAt = $changedAt;

        return $this;
    }

    public function isWet(): bool
    {
        return $this->wet;
    }

    public function setWet(bool $wet): static
    {
        $this->wet = $wet;

        return $this;
    }

    public function isDirty(): bool
    {
        return $this->dirty;
    }

    public function setDirty(bool $dirty): static
    {
        $this->dirty = $dirty;

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $this->note = $note;

        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }
}
