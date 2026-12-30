<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\Baby;
use App\Entity\Feeding;
use App\Tests\Functional\ApiTestCase;

/** Babies belong to their caregivers, and to nobody else. */
final class BabyTest extends ApiTestCase
{
    public function testAddingABabyMakesTheUserItsCaregiver(): void
    {
        $token = $this->signedIn();

        $this->postJson('/api/babies', ['name' => 'Mia', 'birthDate' => '2026-11-01', 'sex' => 'female'], $token);

        self::assertSame(201, $this->statusCode());
        self::assertSame('Mia', $this->decode()['name']);
        self::assertSame('2026-11-01', $this->decode()['birthDate']);
        self::assertSame(['user@example.com'], array_column($this->decode()['caregivers'], 'email'));

        $this->getJson('/api/babies', $token);
        self::assertCount(1, $this->decode()['babies']);
    }

    public function testTheNameAndAValidBirthDateAreRequired(): void
    {
        $token = $this->signedIn();

        $this->postJson('/api/babies', ['name' => '', 'birthDate' => '2026-11-01'], $token);
        self::assertSame(422, $this->statusCode());

        $this->postJson('/api/babies', ['name' => 'Mia', 'birthDate' => '2026-02-30'], $token);
        self::assertSame(422, $this->statusCode());

        $this->postJson('/api/babies', ['name' => 'Mia', 'birthDate' => '2099-01-01'], $token);
        self::assertSame(422, $this->statusCode());

        self::assertSame(0, $this->em->getRepository(Baby::class)->count([]));
    }

    public function testSomeoneElsesBabyIsNotFound(): void
    {
        $other = $this->createUser('other@example.com');
        $baby = $this->createBaby($other);
        $token = $this->signedIn();

        foreach (['GET', 'PATCH', 'DELETE'] as $method) {
            $this->send($method, '/api/babies/' . $baby->getId(), ['name' => 'Mine now'], $token);
            // 404, not 403: a 403 would confirm that the id exists.
            self::assertSame(404, $this->statusCode(), $method);
        }
        $this->getJson("/api/babies/{$baby->getId()}/summary", $token);
        self::assertSame(404, $this->statusCode());

        $this->getJson('/api/babies', $token);
        self::assertSame([], $this->decode()['babies']);
    }

    public function testABabyCanBeRenamed(): void
    {
        $user = $this->createUser();
        $baby = $this->createBaby($user);
        $token = $this->tokenFor('user@example.com');

        $this->send('PATCH', '/api/babies/' . $baby->getId(), ['name' => 'Mia Sophie', 'sex' => null], $token);

        self::assertSame(200, $this->statusCode());
        self::assertSame('Mia Sophie', $this->reload($baby)->getName());
    }

    public function testDeletingABabyDeletesItsEntries(): void
    {
        $user = $this->createUser();
        $baby = $this->createBaby($user);
        $token = $this->tokenFor('user@example.com');
        $this->postJson("/api/babies/{$baby->getId()}/diapers", ['wet' => true, 'dirty' => false], $token);

        $this->send('DELETE', '/api/babies/' . $baby->getId(), null, $token);

        self::assertSame(204, $this->statusCode());
        self::assertSame(0, $this->em->getRepository(Baby::class)->count([]));
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM diaper_change'));
    }

    public function testASecondParentCanBeAddedAndSeesEverything(): void
    {
        $user = $this->createUser();
        $baby = $this->createBaby($user);
        $this->createUser('partner@example.com');
        $token = $this->tokenFor('user@example.com');

        $this->postJson("/api/babies/{$baby->getId()}/caregivers", ['email' => 'Partner@example.com'], $token);
        self::assertSame(200, $this->statusCode());

        $partner = $this->tokenFor('partner@example.com');
        $this->postJson("/api/babies/{$baby->getId()}/diapers", ['wet' => true, 'dirty' => true], $partner);
        self::assertSame(201, $this->statusCode());

        $this->getJson("/api/babies/{$baby->getId()}/diapers", $token);
        self::assertCount(1, $this->decode()['diapers']);
        self::assertSame('partner@example.com', $this->decode()['diapers'][0]['createdBy']);
    }

    public function testAnUnknownAddressCannotBeAdded(): void
    {
        $user = $this->createUser();
        $baby = $this->createBaby($user);
        $token = $this->tokenFor('user@example.com');

        $this->postJson("/api/babies/{$baby->getId()}/caregivers", ['email' => 'nobody@example.com'], $token);

        self::assertSame(404, $this->statusCode());
        self::assertStringContainsString('registrieren', $this->decode()['error']);
    }

    public function testACaregiverCanLeaveButNotTheLastOne(): void
    {
        $user = $this->createUser();
        $partner = $this->createUser('partner@example.com');
        $baby = $this->createBaby($user);
        $baby->addCaregiver($partner);
        $this->em->flush();
        $token = $this->tokenFor('user@example.com');

        $this->send('DELETE', "/api/babies/{$baby->getId()}/caregivers/{$partner->getId()}", null, $token);
        self::assertSame(200, $this->statusCode());

        $this->send('DELETE', "/api/babies/{$baby->getId()}/caregivers/{$user->getId()}", null, $token);
        self::assertSame(409, $this->statusCode());
    }

    public function testTheSummaryCountsTodayAndSuggestsTheOtherSide(): void
    {
        $user = $this->createUser();
        $baby = $this->createBaby($user);
        $token = $this->tokenFor('user@example.com');
        $id = $baby->getId();

        $this->postJson("/api/babies/{$id}/feedings", ['type' => 'breast', 'startedAt' => (new \DateTimeImmutable('-2 hours'))->format(\DATE_ATOM), 'leftSeconds' => 600, 'rightSeconds' => 0], $token);
        $this->postJson("/api/babies/{$id}/diapers", ['wet' => true, 'dirty' => false], $token);
        $this->postJson("/api/babies/{$id}/diapers", ['wet' => true, 'dirty' => true], $token);
        $this->postJson("/api/babies/{$id}/weights", ['grams' => 3870], $token);

        $this->getJson("/api/babies/{$id}/summary", $token);

        self::assertSame(200, $this->statusCode());
        $summary = $this->decode();
        self::assertSame(Feeding::RIGHT, $summary['nextSide']);
        self::assertSame(['count' => 1, 'totalSeconds' => 600, 'bottleMl' => 0], $summary['feedings']);
        self::assertSame(['count' => 2, 'wet' => 2, 'dirty' => 1], $summary['diapers']);
        self::assertSame(3870, $summary['lastWeight']['grams']);
        self::assertNull($summary['runningFeeding']);
    }

    public function testBirthWeightAndVitaminDStartAreOptionalSettings(): void
    {
        $token = $this->signedIn();

        $this->postJson('/api/babies', ['name' => 'Mia', 'birthDate' => '2026-11-01'], $token);
        self::assertNull($this->decode()['birthWeight']);
        self::assertNull($this->decode()['vitaminDFrom']);
        $id = $this->decode()['id'];

        $this->send('PATCH', "/api/babies/{$id}", ['birthWeight' => 3070, 'vitaminDFrom' => '2026-11-08'], $token);
        self::assertSame(200, $this->statusCode());
        self::assertSame(3070, $this->decode()['birthWeight']);
        self::assertSame('2026-11-08', $this->decode()['vitaminDFrom']);

        // An emptied field turns the setting off again.
        $this->send('PATCH', "/api/babies/{$id}", ['birthWeight' => null, 'vitaminDFrom' => ''], $token);
        self::assertNull($this->decode()['birthWeight']);
        self::assertNull($this->decode()['vitaminDFrom']);
    }

    public function testABirthWeightInKilogramsIsRefused(): void
    {
        $token = $this->signedIn();

        $this->postJson('/api/babies', ['name' => 'Mia', 'birthDate' => '2026-11-01', 'birthWeight' => 3], $token);

        self::assertSame(422, $this->statusCode());
    }
}
