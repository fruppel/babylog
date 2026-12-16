<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use App\Tests\Functional\ApiTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:user:promote is the only way ROLE_ADMIN is ever granted — there is no interface for it — and
 * `^/api/admin/` in security.yaml is decided by what it writes.
 */
final class UserPromoteCommandTest extends ApiTestCase
{
    public function testItGrantsAdmin(): void
    {
        $user = $this->createUser('user@example.com');

        self::assertSame(Command::SUCCESS, $this->exitCodeFor(['email' => 'user@example.com']));

        $user = $this->reload($user);
        self::assertContains('ROLE_ADMIN', $user->getRoles());
    }

    public function testDemotingRemovesAdminButLeavesTheUserAbleToLogIn(): void
    {
        $user = $this->createUser('user@example.com', roles: ['ROLE_ADMIN']);

        self::assertSame(Command::SUCCESS, $this->exitCodeFor(['email' => 'user@example.com', '--demote' => true]));

        $user = $this->reload($user);
        self::assertNotContains('ROLE_ADMIN', $user->getRoles());
        // Every route below the admin line requires ROLE_USER, so stripping that too would lock the
        // account out of the whole API rather than out of the admin area.
        self::assertContains('ROLE_USER', $user->getRoles());
    }

    public function testPromotingTwiceChangesNothing(): void
    {
        $user = $this->createUser('user@example.com', roles: ['ROLE_ADMIN']);

        $tester = $this->tester(['email' => 'user@example.com']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('already has ROLE_ADMIN', $tester->getDisplay());

        $user = $this->reload($user);
        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $this->sorted($user->getRoles()));
    }

    public function testDemotingSomeoneWhoIsNotAnAdminChangesNothing(): void
    {
        $user = $this->createUser('user@example.com');

        $tester = $this->tester(['email' => 'user@example.com', '--demote' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('does not have ROLE_ADMIN', $tester->getDisplay());

        $user = $this->reload($user);
        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testAnUnknownAddressFails(): void
    {
        $this->createUser('user@example.com');

        $tester = $this->tester(['email' => 'nobody@example.com']);

        // A typo in an address must not look like a successful promotion — this is run by hand on
        // the server, where the only feedback is the exit code and the line it prints.
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('No user found', $tester->getDisplay());
    }

    public function testTheAddressIsMatchedRegardlessOfCase(): void
    {
        $user = $this->createUser('user@example.com');

        self::assertSame(Command::SUCCESS, $this->exitCodeFor(['email' => 'User@Example.com']));

        self::assertContains('ROLE_ADMIN', $this->reload($user)->getRoles());
    }

    public function testItGrantsAdminWithoutTouchingAnyoneElse(): void
    {
        $this->createUser('user@example.com');
        $other = $this->createUser('other@example.com');

        $this->exitCodeFor(['email' => 'user@example.com']);

        $other = $this->reload($other);
        self::assertSame(['ROLE_USER'], $other->getRoles());
    }

    /** @param array<string,mixed> $input */
    private function exitCodeFor(array $input): int
    {
        return $this->tester($input)->getStatusCode();
    }

    /** @param array<string,mixed> $input */
    private function tester(array $input): CommandTester
    {
        $command = (new Application(static::$kernel))->find('app:user:promote');

        $tester = new CommandTester($command);
        $tester->execute($input);

        return $tester;
    }

    /**
     * @param list<string> $roles
     * @return list<string>
     */
    private function sorted(array $roles): array
    {
        sort($roles);

        return $roles;
    }
}
