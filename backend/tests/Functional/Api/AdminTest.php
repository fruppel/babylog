<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\User;
use App\Tests\Functional\ApiTestCase;

/** The admin panel's API: counts and accounts, never anyone's entries. */
final class AdminTest extends ApiTestCase
{
    public function testStatsCountEverything(): void
    {
        $this->createUser('admin@example.com', roles: ['ROLE_ADMIN']);
        $parent = $this->createUser('parent@example.com');
        $this->createBaby($parent);
        $token = $this->tokenFor('admin@example.com');

        $this->getJson('/api/admin/stats', $token);

        self::assertSame(200, $this->statusCode());
        self::assertSame(2, $this->decode()['users']);
        self::assertSame(1, $this->decode()['babies']);
    }

    public function testTheUserListCarriesNoSecrets(): void
    {
        $this->createUser('admin@example.com', roles: ['ROLE_ADMIN']);
        $token = $this->tokenFor('admin@example.com');

        $this->getJson('/api/admin/users', $token);

        self::assertSame(['id', 'email', 'roles', 'createdAt', 'babies'], array_keys($this->decode()['users'][0]));
    }

    public function testTheBabyListCountsEntriesWithoutShowingThem(): void
    {
        $this->createUser('admin@example.com', roles: ['ROLE_ADMIN']);
        $parent = $this->createUser('parent@example.com');
        $baby = $this->createBaby($parent);
        $parentToken = $this->tokenFor('parent@example.com');
        $this->postJson("/api/babies/{$baby->getId()}/diapers", ['wet' => true, 'dirty' => false], $parentToken);

        $this->getJson('/api/admin/babies', $this->tokenFor('admin@example.com'));

        self::assertSame(1, $this->decode()['babies'][0]['diapers']);
        self::assertSame(0, $this->decode()['babies'][0]['feedings']);
    }

    public function testAnAdminCanGrantAdminToSomeoneElseButNotChangeTheirOwn(): void
    {
        $admin = $this->createUser('admin@example.com', roles: ['ROLE_ADMIN']);
        $other = $this->createUser('other@example.com');
        $token = $this->tokenFor('admin@example.com');

        $this->send('PATCH', "/api/admin/users/{$other->getId()}", ['admin' => true], $token);
        self::assertSame(200, $this->statusCode());
        self::assertTrue($this->reload($other)->isAdmin());

        $this->send('PATCH', "/api/admin/users/{$admin->getId()}", ['admin' => false], $token);
        self::assertSame(409, $this->statusCode());
        self::assertTrue($this->em->getRepository(User::class)->find($admin->getId())->isAdmin());
    }
}
