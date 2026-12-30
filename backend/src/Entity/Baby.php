<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BabyRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * A baby and the people who look after it.
 *
 * Caregivers are equals: whoever is one sees and logs everything, and may add another by e-mail
 * address. That is what lets two parents keep one log from two phones.
 */
#[ORM\Entity(repositoryClass: BabyRepository::class)]
class Baby
{
    public const SEXES = ['female', 'male'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    private string $name;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $birthDate;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $sex = null;

    /** Grams. The reference the weight page measures loss and regain against. */
    #[ORM\Column(nullable: true)]
    private ?int $birthWeight = null;

    /**
     * From this day on the home screen asks once a day whether vitamin D was given; null: never.
     * A setting rather than a fixed age because when to start is the paediatrician's call.
     */
    #[ORM\Column(name: 'vitamin_d_from', type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $vitaminDFrom = null;

    /**
     * Whether pumping one side makes the other one next, as breastfeeding does. Off by default:
     * whether the pump counts is the parents' call.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $pumpingSetsNextSide = false;

    /** @var Collection<int, User> */
    #[ORM\ManyToMany(targetEntity: User::class)]
    #[ORM\JoinTable(name: 'baby_caregiver')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $caregivers;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $name, \DateTimeImmutable $birthDate, User $createdBy)
    {
        $this->name = $name;
        $this->birthDate = $birthDate;
        $this->caregivers = new ArrayCollection([$createdBy]);
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getBirthDate(): \DateTimeImmutable
    {
        return $this->birthDate;
    }

    public function setBirthDate(\DateTimeImmutable $birthDate): static
    {
        $this->birthDate = $birthDate;

        return $this;
    }

    public function getBirthWeight(): ?int
    {
        return $this->birthWeight;
    }

    public function setBirthWeight(?int $birthWeight): static
    {
        $this->birthWeight = $birthWeight;

        return $this;
    }

    public function getVitaminDFrom(): ?\DateTimeImmutable
    {
        return $this->vitaminDFrom;
    }

    public function setVitaminDFrom(?\DateTimeImmutable $vitaminDFrom): static
    {
        $this->vitaminDFrom = $vitaminDFrom;

        return $this;
    }

    public function doesPumpingSetNextSide(): bool
    {
        return $this->pumpingSetsNextSide;
    }

    public function setPumpingSetsNextSide(bool $pumpingSetsNextSide): static
    {
        $this->pumpingSetsNextSide = $pumpingSetsNextSide;

        return $this;
    }

    public function getSex(): ?string
    {
        return $this->sex;
    }

    public function setSex(?string $sex): static
    {
        if ($sex !== null && !in_array($sex, self::SEXES, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown sex "%s".', $sex));
        }
        $this->sex = $sex;

        return $this;
    }

    /** @return list<User> */
    public function getCaregivers(): array
    {
        return array_values($this->caregivers->toArray());
    }

    public function isCaredForBy(User $user): bool
    {
        return $this->caregivers->contains($user);
    }

    public function addCaregiver(User $user): static
    {
        if (!$this->caregivers->contains($user)) {
            $this->caregivers->add($user);
        }

        return $this;
    }

    public function removeCaregiver(User $user): static
    {
        $this->caregivers->removeElement($user);

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
