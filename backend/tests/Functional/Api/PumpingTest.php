<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\Baby;
use App\Entity\Feeding;
use App\Tests\Functional\ApiTestCase;

/** Pumping over HTTP: an amount and the sides it came from, kept apart from the meals. */
final class PumpingTest extends ApiTestCase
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
        $this->postJson($this->url, ['type' => 'pumping', 'amountMl' => 150, 'sides' => 'LR', ...$with], $this->token);
        self::assertSame(201, $this->statusCode());

        return $this->decode()['id'];
    }

    public function testPumpingIsLoggedWithAmountAndSides(): void
    {
        $this->add(['note' => 'morgens']);

        $entry = $this->decode();
        self::assertSame('pumping', $entry['type']);
        self::assertSame(150, $entry['amountMl']);
        self::assertSame('LR', $entry['sides']);
        self::assertSame('morgens', $entry['note']);
        self::assertNull($entry['milk']);
        self::assertFalse($entry['running']);
        self::assertEqualsWithDelta(time(), strtotime($entry['startedAt']), 10);

        $this->getJson("{$this->url}?type=pumping", $this->token);
        self::assertCount(1, $this->decode()['feedings']);
    }

    public function testPumpingNeedsAPlausibleAmountAndKnownSides(): void
    {
        foreach ([['amountMl' => 0], ['amountMl' => 1000], ['amountMl' => null], ['sides' => 'RL'], ['sides' => ''], ['sides' => null]] as $wrong) {
            $this->postJson($this->url, ['type' => 'pumping', 'amountMl' => 150, 'sides' => 'LR', ...$wrong], $this->token);
            self::assertSame(422, $this->statusCode(), json_encode($wrong));
        }
    }

    public function testPumpingCanBeCorrectedFieldByField(): void
    {
        $id = $this->add(['startedAt' => '2026-12-01T20:00:00Z']);

        $this->send('PATCH', "/api/feedings/{$id}", ['sides' => 'R'], $this->token);
        self::assertSame(200, $this->statusCode());
        self::assertSame('R', $this->decode()['sides']);
        self::assertSame(150, $this->decode()['amountMl']);

        $this->send('PATCH', "/api/feedings/{$id}", ['amountMl' => 600, 'startedAt' => '2026-12-01T21:00:00Z'], $this->token);
        self::assertSame('R', $this->decode()['sides']);
        self::assertSame(600, $this->decode()['amountMl']);
        self::assertSame('2026-12-01T21:00:00+00:00', $this->decode()['endedAt']);
    }

    public function testPumpingIsNotAMeal(): void
    {
        $this->postJson($this->url, ['type' => 'breast', 'startedAt' => (new \DateTimeImmutable('-2 hours'))->format(\DATE_ATOM), 'leftSeconds' => 600], $this->token);
        $meal = $this->decode()['id'];
        $this->add();
        $this->add(['amountMl' => 50]);

        $this->getJson("/api/babies/{$this->baby->getId()}/summary", $this->token);

        $summary = $this->decode();
        self::assertSame(['count' => 1, 'totalSeconds' => 600, 'bottleMl' => 0], $summary['feedings']);
        self::assertSame(200, $summary['pumpedMl']);
        self::assertSame($meal, $summary['lastFeeding']['id']);
    }

    public function testPumpingLeavesTheNextSideAloneByDefault(): void
    {
        $this->postJson($this->url, ['type' => 'breast', 'startedAt' => (new \DateTimeImmutable('-2 hours'))->format(\DATE_ATOM), 'leftSeconds' => 600], $this->token);
        $this->add(['sides' => 'R']);
        self::assertSame(Feeding::RIGHT, $this->nextSide());

        // Switching it on applies to what is already logged, and off again takes it back.
        $this->setPumpingSetsNextSide(true);
        self::assertSame(Feeding::LEFT, $this->nextSide());
        $this->setPumpingSetsNextSide(false);
        self::assertSame(Feeding::RIGHT, $this->nextSide());
    }

    public function testTheSettingIsKeptWhenLeftOutAndMustBeABoolean(): void
    {
        $this->setPumpingSetsNextSide(true);

        $this->send('PATCH', "/api/babies/{$this->baby->getId()}", ['name' => 'Mia Sophie'], $this->token);
        self::assertTrue($this->decode()['pumpingSetsNextSide']);

        $this->send('PATCH', "/api/babies/{$this->baby->getId()}", ['pumpingSetsNextSide' => null], $this->token);
        self::assertSame(422, $this->statusCode());

        $this->postJson('/api/babies', ['name' => 'Tom', 'birthDate' => '2026-11-01'], $this->token);
        self::assertFalse($this->decode()['pumpingSetsNextSide']);
    }

    private function setPumpingSetsNextSide(bool $on): void
    {
        $this->send('PATCH', "/api/babies/{$this->baby->getId()}", ['pumpingSetsNextSide' => $on], $this->token);
        self::assertSame(200, $this->statusCode());
    }

    public function testWithTheSettingPumpingOneSideMakesTheOtherOneNext(): void
    {
        $this->setPumpingSetsNextSide(true);
        $at = static fn (string $when) => (new \DateTimeImmutable($when))->format(\DATE_ATOM);
        $this->postJson($this->url, ['type' => 'breast', 'startedAt' => $at('-4 hours'), 'leftSeconds' => 600], $this->token);
        self::assertSame(Feeding::RIGHT, $this->nextSide());

        $this->add(['sides' => 'R', 'startedAt' => $at('-3 hours')]);
        self::assertSame(Feeding::LEFT, $this->nextSide());

        // Both sides, a bottle, and pumping entered late for before the feeding: none changes it.
        $this->add(['sides' => 'LR', 'startedAt' => $at('-2 hours')]);
        $this->postJson($this->url, ['type' => 'bottle', 'amountMl' => 120, 'milk' => 'formula'], $this->token);
        $this->add(['sides' => 'L', 'startedAt' => $at('-5 hours')]);
        self::assertSame(Feeding::LEFT, $this->nextSide());

        $this->postJson($this->url, ['type' => 'breast', 'startedAt' => $at('-1 hour'), 'leftSeconds' => 600], $this->token);
        self::assertSame(Feeding::RIGHT, $this->nextSide());
    }

    /** As the home screen and the Stillen tab get it, which must not disagree. */
    private function nextSide(): ?string
    {
        $this->getJson("/api/babies/{$this->baby->getId()}/summary", $this->token);
        $summary = $this->decode()['nextSide'];
        $this->getJson("{$this->url}/current", $this->token);
        self::assertSame($summary, $this->decode()['nextSide']);

        return $summary;
    }

    public function testTheAdminCountsMealsWithoutPumping(): void
    {
        $this->add();
        $this->postJson($this->url, ['type' => 'bottle', 'amountMl' => 120, 'milk' => 'breast_milk'], $this->token);
        $this->createUser('admin@example.com', roles: ['ROLE_ADMIN']);
        $admin = $this->tokenFor('admin@example.com');

        $this->getJson('/api/admin/stats', $admin);
        self::assertSame(1, $this->decode()['feedings']);
        $this->getJson('/api/admin/babies', $admin);
        self::assertSame(1, $this->decode()['babies'][0]['feedings']);
    }

    public function testSomeoneElsesPumpingIsNotFound(): void
    {
        $id = $this->add();
        $stranger = $this->signedIn('stranger@example.com');

        $this->send('PATCH', "/api/feedings/{$id}", ['amountMl' => 10], $stranger);
        self::assertSame(404, $this->statusCode());
    }
}
