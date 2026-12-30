<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\Baby;
use App\Entity\Feeding;
use App\Tests\Functional\ApiTestCase;

/** Bottles over HTTP: a feeding with an amount and a kind of milk instead of a timer. */
final class BottleTest extends ApiTestCase
{
    private Baby $baby;
    private string $token;
    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->baby = $this->createBaby($this->createUser());
        $this->token = $this->tokenFor('user@example.com');
        $this->url = "/api/babies/{$this->baby->getId()}/feedings";
    }

    /** @param array<string, mixed> $with */
    private function add(array $with = []): int
    {
        $this->postJson($this->url, ['type' => 'bottle', 'amountMl' => 120, 'milk' => 'formula', ...$with], $this->token);
        self::assertSame(201, $this->statusCode());

        return $this->decode()['id'];
    }

    public function testABottleIsLoggedNowUnlessATimeIsGiven(): void
    {
        $this->add();
        $bottle = $this->decode();
        self::assertSame('bottle', $bottle['type']);
        self::assertSame(120, $bottle['amountMl']);
        self::assertSame('formula', $bottle['milk']);
        self::assertFalse($bottle['running']);
        self::assertEqualsWithDelta(time(), strtotime($bottle['startedAt']), 10);

        $this->add(['startedAt' => '2026-12-01T19:55:00+01:00', 'milk' => 'breast_milk', 'note' => 'müde']);
        $bottle = $this->decode();
        self::assertSame('2026-12-01T18:55:00+00:00', $bottle['startedAt']);
        self::assertSame($bottle['startedAt'], $bottle['endedAt']);
        self::assertSame('breast_milk', $bottle['milk']);
        self::assertSame('müde', $bottle['note']);
    }

    public function testABottleNeedsAPlausibleAmountAndAKnownMilk(): void
    {
        foreach ([['amountMl' => 0], ['amountMl' => 501], ['amountMl' => '120'], ['amountMl' => null], ['milk' => 'cocoa'], ['milk' => null]] as $wrong) {
            $this->postJson($this->url, ['type' => 'bottle', 'amountMl' => 120, 'milk' => 'formula', ...$wrong], $this->token);
            self::assertSame(422, $this->statusCode(), json_encode($wrong));
        }
    }

    public function testABottleCanBeCorrectedFieldByField(): void
    {
        $id = $this->add(['startedAt' => '2026-12-01T20:00:00Z']);

        $this->send('PATCH', "/api/feedings/{$id}", ['amountMl' => 90], $this->token);
        self::assertSame(200, $this->statusCode());
        self::assertSame(90, $this->decode()['amountMl']);
        self::assertSame('formula', $this->decode()['milk']);
        self::assertSame('2026-12-01T20:00:00+00:00', $this->decode()['startedAt']);

        $this->send('PATCH', "/api/feedings/{$id}", ['startedAt' => '2026-12-01T21:00:00Z', 'milk' => 'breast_milk'], $this->token);
        self::assertSame(90, $this->decode()['amountMl']);
        self::assertSame('breast_milk', $this->decode()['milk']);
        self::assertSame('2026-12-01T21:00:00+00:00', $this->decode()['endedAt']);

        $this->send('PATCH', "/api/feedings/{$id}", ['amountMl' => 0], $this->token);
        self::assertSame(422, $this->statusCode());
    }

    public function testBottlesAndBreastfeedingsAreListedApartAndTogether(): void
    {
        $this->add();
        $this->postJson($this->url, ['type' => 'breast', 'startedAt' => '2026-12-01T20:00:00Z', 'leftSeconds' => 300], $this->token);

        foreach (['?type=bottle' => ['bottle'], '?type=breast' => ['breast'], '' => ['bottle', 'breast']] as $query => $types) {
            $this->getJson($this->url . $query, $this->token);
            self::assertSame($types, array_column($this->decode()['feedings'], 'type'));
        }
    }

    public function testABottleAtMidnightBelongsToTheDayItStarts(): void
    {
        $this->add(['startedAt' => '2026-12-02T00:00:00Z']);

        $this->getJson("{$this->url}?from=2026-12-02T00:00:00Z&to=2026-12-03T00:00:00Z", $this->token);
        self::assertCount(1, $this->decode()['feedings']);

        $this->getJson("{$this->url}?from=2026-12-01T00:00:00Z&to=2026-12-02T00:00:00Z", $this->token);
        self::assertSame([], $this->decode()['feedings']);
    }

    public function testABottleMayBeGivenWhileTheTimerRuns(): void
    {
        $this->postJson("{$this->url}/start", ['side' => 'L'], $this->token);
        $running = $this->decode()['id'];

        $this->add();

        $this->getJson("{$this->url}/current", $this->token);
        self::assertSame($running, $this->decode()['feeding']['id']);
    }

    public function testTheSummaryAddsUpTheMillilitresAndKeepsTheNextSide(): void
    {
        $this->postJson($this->url, ['type' => 'breast', 'startedAt' => (new \DateTimeImmutable('-2 hours'))->format(\DATE_ATOM), 'leftSeconds' => 600], $this->token);
        $this->add(['startedAt' => (new \DateTimeImmutable('-1 hour'))->format(\DATE_ATOM)]);
        $id = $this->add(['amountMl' => 80]);

        $this->getJson("/api/babies/{$this->baby->getId()}/summary", $this->token);

        $summary = $this->decode();
        self::assertSame(['count' => 3, 'totalSeconds' => 600, 'bottleMl' => 200], $summary['feedings']);
        self::assertSame($id, $summary['lastFeeding']['id']);
        self::assertSame(Feeding::RIGHT, $summary['nextSide']);
    }

    public function testSomeoneElsesBottleIsNotFound(): void
    {
        $id = $this->add();
        $stranger = $this->signedIn('stranger@example.com');

        $this->send('PATCH', "/api/feedings/{$id}", ['amountMl' => 10], $stranger);
        self::assertSame(404, $this->statusCode());
        $this->postJson($this->url, ['type' => 'bottle', 'amountMl' => 120, 'milk' => 'formula'], $stranger);
        self::assertSame(404, $this->statusCode());
    }
}
