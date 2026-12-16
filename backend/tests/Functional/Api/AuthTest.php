<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\User;
use App\Tests\Functional\ApiTestCase;

/**
 * The whole of authentication: registering, obtaining a token, using it, and losing it again. This
 * is the only way into the application, so everything else rests on it.
 */
final class AuthTest extends ApiTestCase
{
    public function testRegistrationCreatesAUserAndSignsItIn(): void
    {
        $this->postJson('/api/auth/register', ['email' => 'new@example.com', 'password' => 'long-enough']);

        self::assertSame(201, $this->statusCode());
        self::assertNotNull($this->em->getRepository(User::class)->findOneBy(['email' => 'new@example.com']));

        // The token works straight away: the next screen is "add your baby", not a login form.
        $token = $this->decode()['token'];
        $this->getJson('/api/auth/me', $token);
        self::assertSame(200, $this->statusCode());
        self::assertSame('new@example.com', $this->decode()['email']);
    }

    public function testTheRegisteredPasswordIsHashed(): void
    {
        $this->postJson('/api/auth/register', ['email' => 'new@example.com', 'password' => 'long-enough']);

        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'new@example.com']);

        self::assertNotSame('long-enough', $user->getPassword());
        self::assertTrue(password_verify('long-enough', $user->getPassword()));
    }

    public function testTheAddressIsStoredTrimmedAndLowerCase(): void
    {
        // Otherwise " Anna@b.de" and "anna@b.de" are two accounts, and only one of them can ever
        // log in with what a phone's keyboard happens to capitalise.
        $this->postJson('/api/auth/register', ['email' => '  Spaced@Example.com  ', 'password' => 'long-enough']);

        self::assertSame(201, $this->statusCode());
        self::assertNotNull($this->em->getRepository(User::class)->findOneBy(['email' => 'spaced@example.com']));
    }

    public function testLoggingInIgnoresTheCaseOfTheAddress(): void
    {
        $this->createUser('user@example.com', 'correct-horse');

        $this->postJson('/api/auth/login', ['email' => 'User@Example.COM', 'password' => 'correct-horse']);

        self::assertSame(200, $this->statusCode());
    }

    public function testRegistrationRejectsAnInvalidEmailAddress(): void
    {
        $this->postJson('/api/auth/register', ['email' => 'not-an-address', 'password' => 'long-enough']);

        self::assertSame(422, $this->statusCode());
        self::assertSame(0, $this->em->getRepository(User::class)->count([]));
    }

    public function testRegistrationRejectsAShortPassword(): void
    {
        $this->postJson('/api/auth/register', ['email' => 'new@example.com', 'password' => 'short']);

        self::assertSame(422, $this->statusCode());
        self::assertSame(0, $this->em->getRepository(User::class)->count([]));
    }

    public function testRegistrationRefusesAnAddressThatIsAlreadyTaken(): void
    {
        $this->createUser('taken@example.com');

        $this->postJson('/api/auth/register', ['email' => 'Taken@example.com', 'password' => 'long-enough']);

        self::assertSame(409, $this->statusCode());
        self::assertSame(1, $this->em->getRepository(User::class)->count([]));
    }

    public function testLoggingInReturnsAToken(): void
    {
        $this->createUser('user@example.com', 'correct-horse');

        $this->postJson('/api/auth/login', ['email' => 'user@example.com', 'password' => 'correct-horse']);

        self::assertSame(200, $this->statusCode());
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $this->decode()['token']);
    }

    public function testTheIssuedTokenLastsThirtyDays(): void
    {
        $user = $this->createUser('user@example.com', 'correct-horse');

        $token = $this->tokenFor('user@example.com');

        $user = $this->reload($user);
        self::assertSame($token, $user->getApiToken());
        self::assertGreaterThan(new \DateTimeImmutable('+29 days'), $user->getApiTokenExpiresAt());
        self::assertLessThan(new \DateTimeImmutable('+31 days'), $user->getApiTokenExpiresAt());
    }

    public function testUsingATokenPushesItsExpiryForward(): void
    {
        $user = $this->createUser();
        $user->setApiToken(str_repeat('c', 64));
        $user->setApiTokenExpiresAt(new \DateTimeImmutable('+2 days'));
        $this->em->flush();

        $this->getJson('/api/auth/me', str_repeat('c', 64));

        self::assertSame(200, $this->statusCode());
        self::assertGreaterThan(new \DateTimeImmutable('+29 days'), $this->reload($user)->getApiTokenExpiresAt());
    }

    public function testTheLoginResponseDoesNotLeakThePassword(): void
    {
        $this->createUser('user@example.com', 'correct-horse');

        $this->postJson('/api/auth/login', ['email' => 'user@example.com', 'password' => 'correct-horse']);

        self::assertSame(['id', 'email', 'roles'], array_keys($this->decode()['user']));
    }

    public function testLoggingInWithAWrongPasswordIsRefused(): void
    {
        $this->createUser('user@example.com', 'correct-horse');

        $this->postJson('/api/auth/login', ['email' => 'user@example.com', 'password' => 'wrong']);

        self::assertSame(401, $this->statusCode());
        self::assertArrayNotHasKey('token', $this->decode());
    }

    public function testAnUnknownAddressIsRefusedExactlyLikeAWrongPassword(): void
    {
        $this->createUser('user@example.com', 'correct-horse');

        $this->postJson('/api/auth/login', ['email' => 'user@example.com', 'password' => 'wrong']);
        $wrongPassword = $this->decode();

        $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'correct-horse']);

        // Two different answers would tell a stranger which addresses are registered here.
        self::assertSame(401, $this->statusCode());
        self::assertSame($wrongPassword, $this->decode());
    }

    public function testAnUnknownTokenIsRefused(): void
    {
        $this->getJson('/api/auth/me', str_repeat('a', 64));

        self::assertSame(401, $this->statusCode());
    }

    public function testAnExpiredTokenIsRefused(): void
    {
        $user = $this->createUser();
        $user->setApiToken(str_repeat('b', 64));
        $user->setApiTokenExpiresAt(new \DateTimeImmutable('-1 minute'));
        $this->em->flush();

        $this->getJson('/api/auth/me', str_repeat('b', 64));

        self::assertSame(401, $this->statusCode());
    }

    public function testATokenStopsWorkingAfterLoggingOut(): void
    {
        $user = $this->createUser('user@example.com', 'correct-horse');
        $token = $this->tokenFor('user@example.com');

        $this->postJson('/api/auth/logout', [], $token);
        self::assertSame(200, $this->statusCode());
        self::assertNull($this->reload($user)->getApiToken());

        $this->getJson('/api/auth/me', $token);
        self::assertSame(401, $this->statusCode());
    }
}
