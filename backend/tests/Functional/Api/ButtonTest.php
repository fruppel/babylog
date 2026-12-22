<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\Baby;
use App\Entity\ButtonToken;
use App\Entity\DiaperChange;
use App\Entity\User;
use App\Tests\Functional\ApiTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * A hardware button logging diaper changes: the token it is given by app:button:create, what that
 * token can and cannot do, and a repeated press not becoming a second diaper.
 */
final class ButtonTest extends ApiTestCase
{
    public function testAPressLogsAChangeInTheNameOfTheTokensCreator(): void
    {
        $user = $this->createUser('parent@example.com');
        $baby = $this->createBaby($user);
        $token = $this->issue($baby, 'parent@example.com');

        $this->press($token, ['wet' => true, 'dirty' => false]);

        self::assertSame(201, $this->statusCode());
        $body = $this->decode();
        self::assertTrue($body['wet']);
        self::assertFalse($body['dirty']);
        self::assertSame('parent@example.com', $body['createdBy']);
        self::assertCount(1, $this->changesOf($baby));
    }

    public function testTheSamePressWithinAMinuteIsNotASecondChange(): void
    {
        $baby = $this->createBaby($this->createUser('parent@example.com'));
        $token = $this->issue($baby, 'parent@example.com');

        $this->press($token, ['wet' => true, 'dirty' => false]);
        $first = $this->decode()['id'];
        $this->press($token, ['wet' => true, 'dirty' => false]);

        self::assertSame(200, $this->statusCode());
        self::assertSame($first, $this->decode()['id']);

        // Another kind right after is a different button, so a change of its own.
        $this->press($token, ['wet' => false, 'dirty' => true]);
        self::assertSame(201, $this->statusCode());
        self::assertCount(2, $this->changesOf($baby));
    }

    public function testAnUnknownOrMissingTokenIsRefused(): void
    {
        $baby = $this->createBaby($this->createUser('parent@example.com'));

        $this->press('not-a-token', ['wet' => true, 'dirty' => false]);
        self::assertSame(401, $this->statusCode());

        $this->postJson('/api/button/diapers', ['wet' => true, 'dirty' => false]);
        self::assertSame(401, $this->statusCode());

        self::assertCount(0, $this->changesOf($baby));
    }

    public function testTheTokenOpensNoOtherRoute(): void
    {
        $baby = $this->createBaby($this->createUser('parent@example.com'));
        $token = $this->issue($baby, 'parent@example.com');

        // Sent the way a user's token is: the firewall must not take it for one.
        $this->getJson("/api/babies/{$baby->getId()}/diapers", $token);
        self::assertSame(401, $this->statusCode());

        $this->client->request('GET', "/api/babies/{$baby->getId()}/diapers", [], [], ['HTTP_AUTHORIZATION' => 'Button ' . $token]);
        self::assertSame(401, $this->statusCode());
    }

    public function testTheTokenStopsWorkingWhenItsCreatorLeavesTheBaby(): void
    {
        $parent = $this->createUser('parent@example.com');
        $partner = $this->createUser('partner@example.com');
        $baby = $this->createBaby($parent);
        $baby->addCaregiver($partner);
        $this->em->flush();
        $token = $this->issue($baby, 'parent@example.com');

        $baby = $this->reload($baby);
        $baby->removeCaregiver($this->em->getRepository(User::class)->find($parent->getId()));
        $this->em->flush();

        $this->press($token, ['wet' => true, 'dirty' => false]);
        self::assertSame(401, $this->statusCode());
    }

    public function testATokenIsOnlyIssuedToACaregiverAndCanBeRevoked(): void
    {
        $baby = $this->createBaby($this->createUser('parent@example.com'));
        $this->createUser('stranger@example.com');

        $refused = $this->command('app:button:create', ['baby' => (string) $baby->getId(), 'email' => 'stranger@example.com']);
        self::assertSame(Command::FAILURE, $refused->getStatusCode());

        $token = $this->issue($baby, 'parent@example.com');
        $id = $this->em->getRepository(ButtonToken::class)->findOneBy([])->getId();

        $revoked = $this->command('app:button:revoke', ['id' => (string) $id]);
        self::assertSame(Command::SUCCESS, $revoked->getStatusCode());

        $this->press($token, ['wet' => true, 'dirty' => false]);
        self::assertSame(401, $this->statusCode());
    }

    /** Through the console command, so the token is one the application actually hands out. */
    private function issue(Baby $baby, string $email): string
    {
        $tester = $this->command('app:button:create', ['baby' => (string) $baby->getId(), 'email' => $email, '--label' => 'Wickeltisch']);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());

        $lines = array_values(array_filter(array_map('trim', explode("\n", $tester->getDisplay()))));

        return end($lines);
    }

    /** @param array<string,string> $arguments */
    private function command(string $name, array $arguments): CommandTester
    {
        $tester = new CommandTester((new Application(static::$kernel))->find($name));
        $tester->execute($arguments);

        return $tester;
    }

    /** @param array<string,bool> $payload */
    private function press(string $token, array $payload): void
    {
        $this->client->request(
            'POST',
            '/api/button/diapers',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Button ' . $token],
            json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }

    /** @return list<DiaperChange> */
    private function changesOf(Baby $baby): array
    {
        $this->em->clear();

        return $this->em->getRepository(DiaperChange::class)->findBy(['baby' => $baby->getId()]);
    }
}
