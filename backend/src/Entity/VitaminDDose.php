<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\VitaminDDoseRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * One daily dose of vitamin D, ticked off on the home screen so the other parent sees it was given
 * and it is not given twice.
 */
#[ORM\Entity(repositoryClass: VitaminDDoseRepository::class)]
#[ORM\Table(name: 'vitamin_d_dose')]
#[ORM\Index(columns: ['baby_id', 'given_at'])]
class VitaminDDose
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Baby $baby;

    #[ORM\Column]
    private \DateTimeImmutable $givenAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $createdBy;

    public function __construct(Baby $baby, \DateTimeImmutable $givenAt, ?User $createdBy)
    {
        $this->baby = $baby;
        $this->givenAt = $givenAt;
        $this->createdBy = $createdBy;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBaby(): Baby
    {
        return $this->baby;
    }

    public function getGivenAt(): \DateTimeImmutable
    {
        return $this->givenAt;
    }

    public function setGivenAt(\DateTimeImmutable $givenAt): static
    {
        $this->givenAt = $givenAt;

        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }
}
