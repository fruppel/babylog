<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ButtonTokenRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * The key of a hardware button (a Shelly script, say) that logs diaper changes for one baby.
 *
 * Not an ApiToken: a device on the wall should not hold a key to the whole account. This one can do
 * one thing — add a diaper change to one baby — and is revoked on its own. It does not expire,
 * because a button pressed only every few days would otherwise stop working without anyone noticing.
 *
 * It acts in the name of whoever created it: entries show that caregiver as their creator, and the
 * token stops working when that person is no longer a caregiver of the baby. Deleting the account
 * or the baby deletes the token.
 */
#[ORM\Entity(repositoryClass: ButtonTokenRepository::class)]
class ButtonToken
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Baby $baby;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $createdBy;

    #[ORM\Column(length: 64, unique: true)]
    private string $tokenHash;

    #[ORM\Column(length: 100)]
    private string $label;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    public function __construct(Baby $baby, User $createdBy, string $token, string $label)
    {
        $this->baby = $baby;
        $this->createdBy = $createdBy;
        $this->tokenHash = ApiToken::hash($token);
        $this->label = $label;
        $this->createdAt = new \DateTimeImmutable();
    }

    /** Whether the token may still act: its creator has to be a caregiver of the baby. */
    public function isValid(): bool
    {
        return $this->baby->isCaredForBy($this->createdBy);
    }

    public function markUsed(\DateTimeImmutable $now): void
    {
        $this->lastUsedAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBaby(): Baby
    {
        return $this->baby;
    }

    public function getCreatedBy(): User
    {
        return $this->createdBy;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }
}
