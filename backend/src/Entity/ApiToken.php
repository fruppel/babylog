<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ApiTokenRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * One signed-in device. A row per sign-in rather than a column on the user, so signing in on the
 * admin or a second phone does not sign the first one out.
 *
 * Only the SHA-256 of the token is stored: a remembered token lives for a year, and a database dump
 * should not be a year's worth of working sessions. A plain hash is enough because the token is 32
 * random bytes, not something a person chose.
 *
 * Sliding: the expiry counts from the last use, not from sign-in, but is pushed forward at most once
 * per refresh interval so a request does not write every time.
 */
#[ORM\Entity(repositoryClass: ApiTokenRepository::class)]
class ApiToken
{
    /** "Angemeldet bleiben": signed out only after a year without opening the app. */
    public const REMEMBERED_LIFETIME = '+365 days';
    private const REMEMBERED_REFRESH = '+364 days';

    /**
     * Without it the browser keeps the token for the tab's lifetime only; this is the server's limit
     * for a tab left open, so a forgotten session on someone else's device does not last.
     */
    public const SESSION_LIFETIME = '+12 hours';
    private const SESSION_REFRESH = '+11 hours';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 64, unique: true)]
    private string $tokenHash;

    #[ORM\Column]
    private bool $remembered;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, string $token, bool $remembered, \DateTimeImmutable $now = new \DateTimeImmutable())
    {
        $this->user = $user;
        $this->tokenHash = self::hash($token);
        $this->remembered = $remembered;
        $this->expiresAt = $now->modify($remembered ? self::REMEMBERED_LIFETIME : self::SESSION_LIFETIME);
        $this->createdAt = $now;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function isExpired(\DateTimeImmutable $now): bool
    {
        return $this->expiresAt < $now;
    }

    /** @return bool whether the expiry moved, i.e. whether there is anything to flush */
    public function slide(\DateTimeImmutable $now): bool
    {
        if ($this->expiresAt >= $now->modify($this->remembered ? self::REMEMBERED_REFRESH : self::SESSION_REFRESH)) {
            return false;
        }
        $this->expiresAt = $now->modify($this->remembered ? self::REMEMBERED_LIFETIME : self::SESSION_LIFETIME);

        return true;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function isRemembered(): bool
    {
        return $this->remembered;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    /** Tests only: a token with a given expiry, without waiting for it. */
    public function setExpiresAt(\DateTimeImmutable $expiresAt): static
    {
        $this->expiresAt = $expiresAt;

        return $this;
    }
}
