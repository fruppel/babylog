<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\Baby;
use App\Entity\Feeding;
use App\Tests\Functional\ApiTestCase;

/** The breastfeeding timer over HTTP: start, tap, stop, reset, enter by hand, correct. */
final class FeedingTest extends ApiTestCase
{
    private Baby $baby;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->baby = $this->createBaby($this->createUser());
        $this->token = $this->tokenFor('user@example.com');
    }

    private function start(string $side = 'L'): int
    {
        $this->postJson("/api/babies/{$this->baby->getId()}/feedings/start", ['side' => $side], $this->token);
        self::assertSame(201, $this->statusCode());

        return $this->decode()['id'];
    }

    public function testStartingRunsTheTimerOnThatSide(): void
    {
        $this->start('R');

        self::assertTrue($this->decode()['running']);
        self::assertSame('R', $this->decode()['activeSide']);

        $this->getJson("/api/babies/{$this->baby->getId()}/feedings/current", $this->token);
        self::assertSame('R', $this->decode()['feeding']['activeSide']);
    }

    public function testOnlyOneFeedingRunsAtATime(): void
    {
        $id = $this->start();

        $this->postJson("/api/babies/{$this->baby->getId()}/feedings/start", ['side' => 'R'], $this->token);

        // The other phone gets the running one back, to show instead.
        self::assertSame(409, $this->statusCode());
        self::assertSame($id, $this->decode()['feeding']['id']);
    }

    public function testTappingSwitchesAndPauses(): void
    {
        $id = $this->start('L');

        $this->postJson("/api/feedings/{$id}/side", ['side' => 'R'], $this->token);
        self::assertSame(200, $this->statusCode());
        self::assertSame('R', $this->decode()['activeSide']);

        $this->postJson("/api/feedings/{$id}/side", ['side' => 'R'], $this->token);
        self::assertNull($this->decode()['activeSide']);
        self::assertTrue($this->decode()['running']);
    }

    public function testStoppingFinishesItAndListsIt(): void
    {
        $id = $this->start();

        $this->postJson("/api/feedings/{$id}/stop", ['note' => 'unruhig'], $this->token);

        self::assertSame(200, $this->statusCode());
        self::assertFalse($this->decode()['running']);
        self::assertNotNull($this->decode()['endedAt']);

        $this->getJson("/api/babies/{$this->baby->getId()}/feedings?type=breast", $this->token);
        self::assertCount(1, $this->decode()['feedings']);
        self::assertSame('unruhig', $this->decode()['feedings'][0]['note']);

        $this->postJson("/api/feedings/{$id}/stop", [], $this->token);
        self::assertSame(409, $this->statusCode());
    }

    public function testRunningFeedingsAreNotInTheList(): void
    {
        $this->start();

        $this->getJson("/api/babies/{$this->baby->getId()}/feedings", $this->token);

        self::assertSame([], $this->decode()['feedings']);
    }

    public function testResettingDeletesTheRunningFeeding(): void
    {
        $id = $this->start();

        $this->send('DELETE', "/api/feedings/{$id}", null, $this->token);

        self::assertSame(204, $this->statusCode());
        self::assertSame(0, $this->em->getRepository(Feeding::class)->count([]));
    }

    public function testMovingTheStartOfARunningFeedingAddsTheTime(): void
    {
        $id = $this->start('L');
        $earlier = (new \DateTimeImmutable('-10 minutes'))->format(\DATE_ATOM);

        $this->send('PATCH', "/api/feedings/{$id}", ['startedAt' => $earlier], $this->token);

        self::assertSame(200, $this->statusCode());
        self::assertGreaterThanOrEqual(600, $this->decode()['leftSeconds']);
        self::assertSame('L', $this->decode()['activeSide']);
    }

    public function testTheDurationOfARunningFeedingCannotBeTyped(): void
    {
        $id = $this->start();

        $this->send('PATCH', "/api/feedings/{$id}", ['leftSeconds' => 60], $this->token);

        self::assertSame(422, $this->statusCode());
    }

    public function testAFeedingCanBeAddedByHand(): void
    {
        $startedAt = '2026-12-01T19:55:00+01:00';

        $this->postJson("/api/babies/{$this->baby->getId()}/feedings", [
            'type' => 'breast',
            'startedAt' => $startedAt,
            'leftSeconds' => 420,
            'rightSeconds' => 300,
        ], $this->token);

        self::assertSame(201, $this->statusCode());
        $feeding = $this->decode();
        // Stored and answered in UTC; the browser shows local time.
        self::assertSame('2026-12-01T18:55:00+00:00', $feeding['startedAt']);
        self::assertSame('2026-12-01T19:07:00+00:00', $feeding['endedAt']);
        self::assertSame(720, $feeding['totalSeconds']);
        self::assertSame('LR', $feeding['sides']);
    }

    public function testAManualFeedingNeedsSomeDurationAndNoFutureStart(): void
    {
        $url = "/api/babies/{$this->baby->getId()}/feedings";

        $this->postJson($url, ['type' => 'breast', 'startedAt' => '2026-12-01T19:55:00Z', 'leftSeconds' => 0, 'rightSeconds' => 0], $this->token);
        self::assertSame(422, $this->statusCode());

        $this->postJson($url, ['type' => 'breast', 'startedAt' => (new \DateTimeImmutable('+1 day'))->format(\DATE_ATOM), 'leftSeconds' => 60], $this->token);
        self::assertSame(422, $this->statusCode());

        $this->postJson($url, ['type' => 'bottle', 'startedAt' => '2026-12-01T19:55:00Z', 'leftSeconds' => 60], $this->token);
        self::assertSame(422, $this->statusCode());
    }

    public function testAFinishedFeedingCanBeCorrected(): void
    {
        $this->postJson("/api/babies/{$this->baby->getId()}/feedings", [
            'type' => 'breast', 'startedAt' => '2026-12-01T20:00:00Z', 'leftSeconds' => 300,
        ], $this->token);
        $id = $this->decode()['id'];

        $this->send('PATCH', "/api/feedings/{$id}", ['rightSeconds' => 120, 'note' => 'ok'], $this->token);

        self::assertSame(200, $this->statusCode());
        self::assertSame(300, $this->decode()['leftSeconds']);
        self::assertSame(120, $this->decode()['rightSeconds']);
        self::assertSame('2026-12-01T20:07:00+00:00', $this->decode()['endedAt']);
    }

    public function testSomeoneElsesFeedingIsNotFound(): void
    {
        $id = $this->start();
        $stranger = $this->signedIn('stranger@example.com');

        $this->postJson("/api/feedings/{$id}/stop", [], $stranger);
        self::assertSame(404, $this->statusCode());

        $this->send('DELETE', "/api/feedings/{$id}", null, $stranger);
        self::assertSame(404, $this->statusCode());
    }

    public function testARangeListsEveryFeedingTouchingItOldestFirst(): void
    {
        $add = fn (string $startedAt, int $seconds) => $this->postJson("/api/babies/{$this->baby->getId()}/feedings", [
            'type' => 'breast', 'startedAt' => $startedAt, 'leftSeconds' => $seconds,
        ], $this->token);
        $add('2026-12-01T23:50:00Z', 1200); // runs past midnight into the range
        $add('2026-12-02T08:00:00Z', 600);
        $add('2026-12-01T20:00:00Z', 600); // the day before
        $add('2026-12-03T00:10:00Z', 600); // the day after

        $this->getJson("/api/babies/{$this->baby->getId()}/feedings?from=2026-12-02T00:00:00Z&to=2026-12-03T00:00:00Z", $this->token);

        self::assertSame(200, $this->statusCode());
        self::assertSame(
            ['2026-12-01T23:50:00+00:00', '2026-12-02T08:00:00+00:00'],
            array_column($this->decode()['feedings'], 'startedAt'),
        );
    }

    public function testARangeMayEndInTheFutureButNotBeAnyLength(): void
    {
        $base = "/api/babies/{$this->baby->getId()}/feedings";
        $from = rawurlencode((new \DateTimeImmutable('-6 days'))->format(\DATE_ATOM));
        $to = rawurlencode((new \DateTimeImmutable('+1 day'))->format(\DATE_ATOM));

        $this->getJson("{$base}?from={$from}&to={$to}", $this->token);
        self::assertSame(200, $this->statusCode());

        $this->getJson("{$base}?from=2026-12-02T00:00:00Z&to=2026-12-01T00:00:00Z", $this->token);
        self::assertSame(422, $this->statusCode());

        $this->getJson("{$base}?from=2026-10-01T00:00:00Z&to=2026-12-01T00:00:00Z", $this->token);
        self::assertSame(422, $this->statusCode());

        $this->getJson("{$base}?from=2026-12-01T00:00:00Z", $this->token);
        self::assertSame(422, $this->statusCode());
    }
}
