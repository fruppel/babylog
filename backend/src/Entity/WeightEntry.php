<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\WeightEntryRepository;
use Doctrine\ORM\Mapping as ORM;

/** One weighing, in grams: whole numbers, and what scales and the paediatrician report. */
#[ORM\Entity(repositoryClass: WeightEntryRepository::class)]
#[ORM\Index(columns: ['baby_id', 'measured_at'])]
class WeightEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Baby $baby;

    #[ORM\Column]
    private \DateTimeImmutable $measuredAt;

    #[ORM\Column]
    private int $grams;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $note = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $createdBy;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Baby $baby, \DateTimeImmutable $measuredAt, int $grams, ?User $createdBy)
    {
        $this->baby = $baby;
        $this->measuredAt = $measuredAt;
        $this->grams = $grams;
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

    public function getMeasuredAt(): \DateTimeImmutable
    {
        return $this->measuredAt;
    }

    public function setMeasuredAt(\DateTimeImmutable $measuredAt): static
    {
        $this->measuredAt = $measuredAt;

        return $this;
    }

    public function getGrams(): int
    {
        return $this->grams;
    }

    public function setGrams(int $grams): static
    {
        $this->grams = $grams;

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
