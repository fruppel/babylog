<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\Baby;
use App\Tests\Functional\ApiTestCase;

/** Diaper changes and weighings: logged, listed newest first, corrected and deleted. */
final class DiaperAndWeightTest extends ApiTestCase
{
    private Baby $baby;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->baby = $this->createBaby($this->createUser());
        $this->token = $this->tokenFor('user@example.com');
    }

    public function testADiaperChangeIsLoggedNowUnlessATimeIsGiven(): void
    {
        $id = $this->baby->getId();

        $this->postJson("/api/babies/{$id}/diapers", ['wet' => true, 'dirty' => false], $this->token);
        self::assertSame(201, $this->statusCode());
        $now = new \DateTimeImmutable($this->decode()['changedAt']);
        self::assertLessThan(5, abs($now->getTimestamp() - time()));

        $this->postJson("/api/babies/{$id}/diapers", ['wet' => false, 'dirty' => true, 'changedAt' => '2026-12-01T08:00:00+01:00'], $this->token);
        self::assertSame('2026-12-01T07:00:00+00:00', $this->decode()['changedAt']);

        $this->getJson("/api/babies/{$id}/diapers", $this->token);
        $list = $this->decode()['diapers'];
        self::assertCount(2, $list);
        self::assertTrue($list[0]['wet'], 'newest first');
    }

    public function testADiaperChangeNeedsBothFlags(): void
    {
        $this->postJson("/api/babies/{$this->baby->getId()}/diapers", ['wet' => true], $this->token);

        self::assertSame(422, $this->statusCode());
    }

    public function testADiaperChangeCanBeCorrectedAndDeleted(): void
    {
        $this->postJson("/api/babies/{$this->baby->getId()}/diapers", ['wet' => true, 'dirty' => false], $this->token);
        $id = $this->decode()['id'];

        $this->send('PATCH', "/api/diapers/{$id}", ['dirty' => true, 'note' => 'grünlich'], $this->token);
        self::assertTrue($this->decode()['dirty']);
        self::assertSame('grünlich', $this->decode()['note']);

        $this->send('DELETE', "/api/diapers/{$id}", null, $this->token);
        self::assertSame(204, $this->statusCode());
    }

    public function testAWeightIsLoggedInGrams(): void
    {
        $this->postJson("/api/babies/{$this->baby->getId()}/weights", ['grams' => 4120, 'measuredAt' => '2026-12-10T10:00:00Z'], $this->token);

        self::assertSame(201, $this->statusCode());
        self::assertSame(4120, $this->decode()['grams']);
    }

    public function testImplausibleWeightsAreRefused(): void
    {
        foreach ([4, 4.12, 120000, '4120'] as $grams) {
            $this->postJson("/api/babies/{$this->baby->getId()}/weights", ['grams' => $grams], $this->token);
            self::assertSame(422, $this->statusCode(), var_export($grams, true));
        }
    }

    public function testAWeightCanBeCorrectedAndDeleted(): void
    {
        $this->postJson("/api/babies/{$this->baby->getId()}/weights", ['grams' => 4120], $this->token);
        $id = $this->decode()['id'];

        $this->send('PATCH', "/api/weights/{$id}", ['grams' => 4210], $this->token);
        self::assertSame(4210, $this->decode()['grams']);

        $this->send('DELETE', "/api/weights/{$id}", null, $this->token);
        self::assertSame(204, $this->statusCode());

        $this->getJson("/api/babies/{$this->baby->getId()}/weights", $this->token);
        self::assertSame([], $this->decode()['weights']);
    }

    public function testSomeoneElsesEntriesAreNotFound(): void
    {
        $this->postJson("/api/babies/{$this->baby->getId()}/weights", ['grams' => 4120], $this->token);
        $weight = $this->decode()['id'];
        $stranger = $this->signedIn('stranger@example.com');

        $this->send('PATCH', "/api/weights/{$weight}", ['grams' => 1000], $stranger);
        self::assertSame(404, $this->statusCode());

        $this->postJson("/api/babies/{$this->baby->getId()}/diapers", ['wet' => true, 'dirty' => false], $stranger);
        self::assertSame(404, $this->statusCode());
    }
}
