<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\FeedingRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A meal — breastfeeding or a bottle — or a pumping session. `type` is there so solids can join as a
 * further kind of the same thing, listed and summed alongside, rather than as a new table.
 *
 * A bottle is an amount and a kind of milk at one moment, pumping an amount and the sides it came
 * from: neither is ever running, and both end when they start. Pumping is not a meal (MEALS): the
 * baby drank nothing, so it is neither counted as one nor "the last time it ate".
 *
 * A breastfeeding is timed per side. While it runs, at most one side is active: its time so far is
 * what is stored in `leftSeconds`/`rightSeconds` plus the time since `activeSince`. Tapping the
 * other side moves the clock there; tapping the active side pauses; stopping sets `endedAt`. The
 * state lives on the server, not in the browser, so the timer survives a reload and both parents'
 * phones show the same one.
 *
 * Every method that depends on the time takes it as an argument, so the arithmetic is testable
 * without a clock.
 */
#[ORM\Entity(repositoryClass: FeedingRepository::class)]
#[ORM\Index(columns: ['baby_id', 'started_at'])]
class Feeding
{
    public const TYPE_BREAST = 'breast';
    public const TYPE_BOTTLE = 'bottle';
    public const TYPE_PUMPING = 'pumping';
    public const TYPES = [self::TYPE_BREAST, self::TYPE_BOTTLE, self::TYPE_PUMPING];
    /** The types in which the baby ate. */
    public const MEALS = [self::TYPE_BREAST, self::TYPE_BOTTLE];

    public const MILK_BREAST = 'breast_milk';
    public const MILK_FORMULA = 'formula';
    public const MILKS = [self::MILK_BREAST, self::MILK_FORMULA];

    public const LEFT = 'L';
    public const RIGHT = 'R';
    public const SIDES = [self::LEFT, self::RIGHT];
    public const BOTH = 'LR';
    public const PUMPED_SIDES = [self::LEFT, self::RIGHT, self::BOTH];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Baby $baby;

    #[ORM\Column(length: 20)]
    private string $type;

    #[ORM\Column]
    private \DateTimeImmutable $startedAt;

    /** Null while the feeding is running. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $endedAt = null;

    /** Time on the left side, not counting the running stretch since activeSince. */
    #[ORM\Column]
    private int $leftSeconds = 0;

    #[ORM\Column]
    private int $rightSeconds = 0;

    /** The side the clock is running on; null when paused or finished. */
    #[ORM\Column(length: 1, nullable: true)]
    private ?string $activeSide = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $activeSince = null;

    /** The side last fed on, which helps decide where the next feeding should start. */
    #[ORM\Column(length: 1, nullable: true)]
    private ?string $lastSide = null;

    /** What was drunk from the bottle or pumped, in millilitres; null for a breastfeeding. */
    #[ORM\Column(nullable: true)]
    private ?int $amountMl = null;

    /** What was in the bottle, one of MILKS; null for any other type. */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $milk = null;

    /** The sides pumped, one of PUMPED_SIDES; null for any other type. */
    #[ORM\Column(length: 2, nullable: true)]
    private ?string $pumpedSides = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $note = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $createdBy;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    private function __construct(Baby $baby, string $type, \DateTimeImmutable $startedAt, ?User $createdBy)
    {
        $this->baby = $baby;
        $this->type = $type;
        $this->startedAt = $startedAt;
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
    }

    /** A breastfeeding with the timer running on $side from $now. */
    public static function startBreast(Baby $baby, string $side, \DateTimeImmutable $now, ?User $createdBy): self
    {
        self::assertSide($side);
        $feeding = new self($baby, self::TYPE_BREAST, $now, $createdBy);
        $feeding->activeSide = $side;
        $feeding->activeSince = $now;
        $feeding->lastSide = $side;

        return $feeding;
    }

    /** A finished breastfeeding entered after the fact. */
    public static function manualBreast(Baby $baby, \DateTimeImmutable $startedAt, int $leftSeconds, int $rightSeconds, ?string $lastSide, ?User $createdBy): self
    {
        $feeding = new self($baby, self::TYPE_BREAST, $startedAt, $createdBy);
        $feeding->correct($startedAt, $leftSeconds, $rightSeconds, $lastSide);

        return $feeding;
    }

    public static function bottle(Baby $baby, \DateTimeImmutable $startedAt, int $amountMl, string $milk, ?User $createdBy): self
    {
        $feeding = new self($baby, self::TYPE_BOTTLE, $startedAt, $createdBy);
        $feeding->correctBottle($startedAt, $amountMl, $milk);

        return $feeding;
    }

    public static function pumping(Baby $baby, \DateTimeImmutable $startedAt, int $amountMl, string $sides, ?User $createdBy): self
    {
        $feeding = new self($baby, self::TYPE_PUMPING, $startedAt, $createdBy);
        $feeding->correctPumping($startedAt, $amountMl, $sides);

        return $feeding;
    }

    /**
     * Tapping a side while running: the active side pauses, any other side takes over (or resumes
     * from a pause).
     */
    public function tap(string $side, \DateTimeImmutable $now): void
    {
        self::assertSide($side);
        $this->assertRunning();

        $wasActive = $this->activeSide;
        $this->settle($now);

        if ($wasActive !== $side) {
            $this->activeSide = $side;
            $this->activeSince = $now;
            $this->lastSide = $side;
        }
    }

    public function stop(\DateTimeImmutable $now): void
    {
        $this->assertRunning();
        $this->settle($now);
        $this->endedAt = max($now, $this->startedAt);
    }

    /**
     * Moves the start of a running feeding, for a timer started late. The time gained or lost goes
     * to the side the feeding is on right now (or was last on, when paused): that is the side that
     * was running while nobody had pressed the button yet. Never below zero.
     */
    public function moveStart(\DateTimeImmutable $startedAt, \DateTimeImmutable $now): void
    {
        $this->assertRunning();
        if ($startedAt > $now) {
            throw new \DomainException('Der Beginn kann nicht in der Zukunft liegen.');
        }

        $active = $this->activeSide;
        $this->settle($now);
        $delta = $this->startedAt->getTimestamp() - $startedAt->getTimestamp();
        $side = $active ?? $this->lastSide ?? self::LEFT;

        if ($side === self::LEFT) {
            $this->leftSeconds = max(0, $this->leftSeconds + $delta);
        } else {
            $this->rightSeconds = max(0, $this->rightSeconds + $delta);
        }
        $this->startedAt = $startedAt;

        // Settling paused the clock; a running side keeps running from here.
        if ($active !== null) {
            $this->activeSide = $active;
            $this->activeSince = $now;
        }
    }

    /** Overwrites a finished breastfeeding's figures; its end follows from start and duration. */
    public function correct(\DateTimeImmutable $startedAt, int $leftSeconds, int $rightSeconds, ?string $lastSide): void
    {
        $this->assertType(self::TYPE_BREAST);
        if ($leftSeconds < 0 || $rightSeconds < 0) {
            throw new \DomainException('Die Dauer kann nicht negativ sein.');
        }
        if ($lastSide !== null) {
            self::assertSide($lastSide);
        }

        $this->startedAt = $startedAt;
        $this->leftSeconds = $leftSeconds;
        $this->rightSeconds = $rightSeconds;
        $this->lastSide = $lastSide ?? match (true) {
            $rightSeconds > 0 && $leftSeconds === 0 => self::RIGHT,
            $leftSeconds > 0 && $rightSeconds === 0 => self::LEFT,
            default => $this->lastSide,
        };
        $this->activeSide = null;
        $this->activeSince = null;
        $this->endedAt = $startedAt->modify(sprintf('+%d seconds', $leftSeconds + $rightSeconds));
    }

    /** Overwrites a bottle's figures. */
    public function correctBottle(\DateTimeImmutable $startedAt, int $amountMl, string $milk): void
    {
        $this->assertType(self::TYPE_BOTTLE);
        if (!in_array($milk, self::MILKS, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown milk "%s".', $milk));
        }

        $this->setAmountAt($startedAt, $amountMl);
        $this->milk = $milk;
    }

    /** Overwrites a pumping session's figures. */
    public function correctPumping(\DateTimeImmutable $startedAt, int $amountMl, string $sides): void
    {
        $this->assertType(self::TYPE_PUMPING);
        if (!in_array($sides, self::PUMPED_SIDES, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown sides "%s".', $sides));
        }

        $this->setAmountAt($startedAt, $amountMl);
        $this->pumpedSides = $sides;
    }

    /** An amount belongs to a moment, not a stretch of time. */
    private function setAmountAt(\DateTimeImmutable $startedAt, int $amountMl): void
    {
        if ($amountMl <= 0) {
            throw new \DomainException('Die Menge muss größer als null sein.');
        }

        $this->startedAt = $startedAt;
        $this->endedAt = $startedAt;
        $this->amountMl = $amountMl;
    }

    public function secondsOn(string $side, \DateTimeImmutable $now): int
    {
        $stored = $side === self::LEFT ? $this->leftSeconds : $this->rightSeconds;
        if ($this->activeSide !== $side || $this->activeSince === null) {
            return $stored;
        }

        return $stored + max(0, $now->getTimestamp() - $this->activeSince->getTimestamp());
    }

    public function totalSeconds(\DateTimeImmutable $now): int
    {
        return $this->secondsOn(self::LEFT, $now) + $this->secondsOn(self::RIGHT, $now);
    }

    /** "L", "R", "LR" or "": which sides this feeding used, or which were pumped. */
    public function sidesUsed(\DateTimeImmutable $now): string
    {
        if ($this->pumpedSides !== null) {
            return $this->pumpedSides;
        }

        return ($this->secondsOn(self::LEFT, $now) > 0 || $this->activeSide === self::LEFT ? 'L' : '')
            . ($this->secondsOn(self::RIGHT, $now) > 0 || $this->activeSide === self::RIGHT ? 'R' : '');
    }

    /** Adds the running stretch to its side and stops the clock there. */
    private function settle(\DateTimeImmutable $now): void
    {
        if ($this->activeSide !== null) {
            $this->leftSeconds = $this->secondsOn(self::LEFT, $now);
            $this->rightSeconds = $this->secondsOn(self::RIGHT, $now);
        }
        $this->activeSide = null;
        $this->activeSince = null;
    }

    private function assertRunning(): void
    {
        if (!$this->isRunning()) {
            throw new \DomainException('Diese Mahlzeit ist bereits beendet.');
        }
    }

    private function assertType(string $type): void
    {
        if ($this->type !== $type) {
            throw new \LogicException(sprintf('A feeding of type "%s" cannot be corrected as "%s".', $this->type, $type));
        }
    }

    private static function assertSide(string $side): void
    {
        if (!in_array($side, self::SIDES, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown side "%s".', $side));
        }
    }

    public function isRunning(): bool
    {
        return $this->endedAt === null;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBaby(): Baby
    {
        return $this->baby;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function isMeal(): bool
    {
        return in_array($this->type, self::MEALS, true);
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getEndedAt(): ?\DateTimeImmutable
    {
        return $this->endedAt;
    }

    public function getActiveSide(): ?string
    {
        return $this->activeSide;
    }

    public function getLastSide(): ?string
    {
        return $this->lastSide;
    }

    public function getAmountMl(): ?int
    {
        return $this->amountMl;
    }

    public function getMilk(): ?string
    {
        return $this->milk;
    }

    public function getPumpedSides(): ?string
    {
        return $this->pumpedSides;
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
