<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;

/**
 * getRoles() does not return what was stored — it adds ROLE_USER on the way out. Every access rule
 * in security.yaml below the admin line rests on that, so it is worth pinning rather than assuming.
 */
final class UserTest extends TestCase
{
    public function testEveryUserHasRoleUser(): void
    {
        self::assertSame(['ROLE_USER'], (new User())->getRoles());
    }

    public function testRoleUserIsNotDuplicatedWhenItIsAlsoStored(): void
    {
        $user = (new User())->setRoles(['ROLE_USER', 'ROLE_ADMIN']);

        self::assertSame(['ROLE_USER', 'ROLE_ADMIN'], $user->getRoles());
    }

    public function testGrantingAndRevokingAdminKeepsRoleUser(): void
    {
        $user = (new User())->setAdmin(true);
        self::assertTrue($user->isAdmin());

        $user->setAdmin(false);
        self::assertFalse($user->isAdmin());
        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testTheAddressIsStoredTrimmedAndLowerCase(): void
    {
        $user = (new User())->setEmail('  Someone@Example.COM ');

        self::assertSame('someone@example.com', $user->getEmail());
        self::assertSame('someone@example.com', $user->getUserIdentifier());
    }

    public function testANewUserHasNoToken(): void
    {
        $user = new User();

        self::assertNull($user->getApiToken());
        self::assertNull($user->getApiTokenExpiresAt());
    }
}
