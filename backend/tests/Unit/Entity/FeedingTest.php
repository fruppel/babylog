<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Baby;
use App\Entity\Feeding;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

/**
 * The breastfeeding timer's arithmetic: what each side has accumulated after a sequence of taps.
 * Every step takes the time as an argument, so these run without a clock.
 */
final class FeedingTest extends TestCase
{
    private Baby $baby;

    protected function setUp(): void
    {
        $this->baby = new Baby('Mia', new \DateTimeImmutable('2026-11-01'), (new User())->setEmail('a@example.com'));
    }

    private static function at(int $seconds): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('2026-12-14T20:00:00+00:00'))->modify("+{$seconds} seconds");
    }

    public function testAStartedFeedingCountsOnTheStartingSide(): void
    {
        $feeding = Feeding::startBreast($this->baby, Feeding::LEFT, self::at(0), null);

        self::assertTrue($feeding->isRunning());
        self::assertSame(Feeding::LEFT, $feeding->getActiveSide());
        self::assertSame(90, $feeding->secondsOn(Feeding::LEFT, self::at(90)));
        self::assertSame(0, $feeding->secondsOn(Feeding::RIGHT, self::at(90)));
        self::assertSame(90, $feeding->totalSeconds(self::at(90)));
    }

    public function testTappingTheOtherSideSwitchesTheClockThere(): void
    {
        $feeding = Feeding::startBreast($this->baby, Feeding::LEFT, self::at(0), null);

        $feeding->tap(Feeding::RIGHT, self::at(300));

        self::assertSame(Feeding::RIGHT, $feeding->getActiveSide());
        self::assertSame(300, $feeding->secondsOn(Feeding::LEFT, self::at(500)));
        self::assertSame(200, $feeding->secondsOn(Feeding::RIGHT, self::at(500)));
        self::assertSame(Feeding::RIGHT, $feeding->getLastSide());
    }

    public function testTappingTheActiveSidePausesAndTappingAgainResumes(): void
    {
        $feeding = Feeding::startBreast($this->baby, Feeding::LEFT, self::at(0), null);

        $feeding->tap(Feeding::LEFT, self::at(60));
        self::assertNull($feeding->getActiveSide());
        // The pause does not count.
        self::assertSame(60, $feeding->totalSeconds(self::at(600)));

        $feeding->tap(Feeding::LEFT, self::at(600));
        self::assertSame(90, $feeding->secondsOn(Feeding::LEFT, self::at(630)));
        self::assertTrue($feeding->isRunning());
    }

    public function testStoppingFreezesTheDurations(): void
    {
        $feeding = Feeding::startBreast($this->baby, Feeding::LEFT, self::at(0), null);
        $feeding->tap(Feeding::RIGHT, self::at(100));

        $feeding->stop(self::at(250));

        self::assertFalse($feeding->isRunning());
        self::assertEquals(self::at(250), $feeding->getEndedAt());
        self::assertSame(100, $feeding->secondsOn(Feeding::LEFT, self::at(9999)));
        self::assertSame(150, $feeding->secondsOn(Feeding::RIGHT, self::at(9999)));
        self::assertSame('LR', $feeding->sidesUsed(self::at(9999)));
    }

    public function testAFinishedFeedingCannotBeTappedOrStoppedAgain(): void
    {
        $feeding = Feeding::startBreast($this->baby, Feeding::LEFT, self::at(0), null);
        $feeding->stop(self::at(10));

        $this->expectException(\DomainException::class);
        $feeding->tap(Feeding::RIGHT, self::at(20));
    }

    public function testMovingTheStartEarlierCreditsTheRunningSide(): void
    {
        // The timer was started five minutes late: those minutes were on the side it runs on.
        $feeding = Feeding::startBreast($this->baby, Feeding::RIGHT, self::at(300), null);

        $feeding->moveStart(self::at(0), self::at(360));

        self::assertEquals(self::at(0), $feeding->getStartedAt());
        self::assertSame(360, $feeding->secondsOn(Feeding::RIGHT, self::at(360)));
        // And it is still running.
        self::assertSame(Feeding::RIGHT, $feeding->getActiveSide());
        self::assertSame(370, $feeding->secondsOn(Feeding::RIGHT, self::at(370)));
    }

    public function testMovingTheStartLaterNeverGoesBelowZero(): void
    {
        $feeding = Feeding::startBreast($this->baby, Feeding::LEFT, self::at(0), null);
        $feeding->tap(Feeding::LEFT, self::at(30)); // paused after 30 seconds

        $feeding->moveStart(self::at(100), self::at(200));

        self::assertSame(0, $feeding->secondsOn(Feeding::LEFT, self::at(200)));
        self::assertNull($feeding->getActiveSide(), 'a paused feeding stays paused');
    }

    public function testTheStartCannotMoveIntoTheFuture(): void
    {
        $feeding = Feeding::startBreast($this->baby, Feeding::LEFT, self::at(0), null);

        $this->expectException(\DomainException::class);
        $feeding->moveStart(self::at(120), self::at(60));
    }

    public function testAManualFeedingEndsAfterItsDuration(): void
    {
        $feeding = Feeding::manualBreast($this->baby, self::at(0), 600, 300, null, null);

        self::assertFalse($feeding->isRunning());
        self::assertEquals(self::at(900), $feeding->getEndedAt());
        self::assertSame(900, $feeding->totalSeconds(self::at(5000)));
    }

    public function testAManualFeedingOnOneSideRemembersThatSide(): void
    {
        $feeding = Feeding::manualBreast($this->baby, self::at(0), 0, 300, null, null);

        self::assertSame(Feeding::RIGHT, $feeding->getLastSide());
        self::assertSame('R', $feeding->sidesUsed(self::at(5000)));
    }

    public function testNegativeDurationsAreRefused(): void
    {
        $this->expectException(\DomainException::class);
        Feeding::manualBreast($this->baby, self::at(0), -1, 300, null, null);
    }

    public function testAnUnknownSideIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Feeding::startBreast($this->baby, 'X', self::at(0), null);
    }
}
