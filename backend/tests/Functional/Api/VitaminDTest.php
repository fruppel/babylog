<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\Baby;
use App\Entity\VitaminDDose;
use App\Tests\Functional\ApiTestCase;

/** The daily vitamin D tick: once a day per baby, seen by both parents, undoable. */
final class VitaminDTest extends ApiTestCase
{
    private Baby $baby;
    private string $token;
    private string $midnight;

    protected function setUp(): void
    {
        parent::setUp();
        $this->baby = $this->createBaby($this->createUser());
        $this->token = $this->tokenFor('user@example.com');
        $this->midnight = (new \DateTimeImmutable('today'))->format(\DATE_ATOM);
    }

    public function testGivingItShowsInTheSummaryForTheOtherParent(): void
    {
        $partner = $this->createUser('partner@example.com');
        $this->baby->addCaregiver($partner);
        $this->em->flush();

        $this->postJson("/api/babies/{$this->baby->getId()}/vitamin-d", ['since' => $this->midnight], $this->token);
        self::assertSame(201, $this->statusCode());

        $this->getJson("/api/babies/{$this->baby->getId()}/summary?since=" . rawurlencode($this->midnight), $this->tokenFor('partner@example.com'));
        self::assertSame('user@example.com', $this->decode()['vitaminD']['createdBy']);
    }

    public function testItIsGivenOnlyOnceADay(): void
    {
        $this->postJson("/api/babies/{$this->baby->getId()}/vitamin-d", ['since' => $this->midnight], $this->token);
        $first = $this->decode()['id'];

        $this->postJson("/api/babies/{$this->baby->getId()}/vitamin-d", ['since' => $this->midnight], $this->token);

        // The answer carries the dose already given, so the second phone shows it instead.
        self::assertSame(409, $this->statusCode());
        self::assertSame($first, $this->decode()['dose']['id']);
        self::assertSame(1, $this->em->getRepository(VitaminDDose::class)->count([]));
    }

    public function testYesterdaysDoseDoesNotCountForToday(): void
    {
        $this->em->persist(new VitaminDDose($this->baby, new \DateTimeImmutable('-1 day -1 hour'), null));
        $this->em->flush();

        $this->getJson("/api/babies/{$this->baby->getId()}/summary?since=" . rawurlencode($this->midnight), $this->token);
        self::assertNull($this->decode()['vitaminD']);

        $this->postJson("/api/babies/{$this->baby->getId()}/vitamin-d", ['since' => $this->midnight], $this->token);
        self::assertSame(201, $this->statusCode());
    }

    public function testEarlierDosesAreListedNewestFirst(): void
    {
        foreach (['-3 days', '-1 day', '-2 days'] as $when) {
            $this->em->persist(new VitaminDDose($this->baby, new \DateTimeImmutable($when), null));
        }
        $other = $this->createBaby($this->createUser('other@example.com'));
        $this->em->persist(new VitaminDDose($other, new \DateTimeImmutable('-1 day'), null));
        $this->em->flush();

        $this->getJson("/api/babies/{$this->baby->getId()}/vitamin-d", $this->token);

        self::assertSame(200, $this->statusCode());
        $times = array_column($this->decode()['doses'], 'givenAt');
        $sorted = $times;
        rsort($sorted);
        self::assertCount(3, $times);
        self::assertSame($sorted, $times);
    }

    public function testATickCanBeUndone(): void
    {
        $this->postJson("/api/babies/{$this->baby->getId()}/vitamin-d", ['since' => $this->midnight], $this->token);
        $id = $this->decode()['id'];

        $this->send('DELETE', "/api/vitamin-d/{$id}", null, $this->token);

        self::assertSame(204, $this->statusCode());
        self::assertSame(0, $this->em->getRepository(VitaminDDose::class)->count([]));
    }

    public function testSomeoneElsesBabyAndDoseAreNotFound(): void
    {
        $this->postJson("/api/babies/{$this->baby->getId()}/vitamin-d", ['since' => $this->midnight], $this->token);
        $id = $this->decode()['id'];
        $stranger = $this->signedIn('stranger@example.com');

        $this->postJson("/api/babies/{$this->baby->getId()}/vitamin-d", ['since' => $this->midnight], $stranger);
        self::assertSame(404, $this->statusCode());

        $this->getJson("/api/babies/{$this->baby->getId()}/vitamin-d", $stranger);
        self::assertSame(404, $this->statusCode());

        $this->send('DELETE', "/api/vitamin-d/{$id}", null, $stranger);
        self::assertSame(404, $this->statusCode());
    }
}
