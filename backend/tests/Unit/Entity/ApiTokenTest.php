<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\ApiToken;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class ApiTokenTest extends TestCase
{
    private const NOW = '2026-12-16 12:00:00';

    public function testAFreshTokenIsNotWrittenAgainOnItsNextUse(): void
    {
        $now = new \DateTimeImmutable(self::NOW);
        $token = new ApiToken(new User(), 'secret', true, $now);

        self::assertFalse($token->slide($now->modify('+1 hour')));
    }

    public function testARememberedTokenSlidesOnceADay(): void
    {
        $now = new \DateTimeImmutable(self::NOW);
        $token = new ApiToken(new User(), 'secret', true, $now);

        self::assertTrue($token->slide($now->modify('+25 hours')));
        self::assertEquals($now->modify('+25 hours')->modify('+365 days'), $token->getExpiresAt());
    }

    public function testASessionTokenSlidesHourly(): void
    {
        $now = new \DateTimeImmutable(self::NOW);
        $token = new ApiToken(new User(), 'secret', false, $now);

        self::assertFalse($token->slide($now->modify('+30 minutes')));
        self::assertTrue($token->slide($now->modify('+61 minutes')));
        self::assertEquals($now->modify('+61 minutes')->modify('+12 hours'), $token->getExpiresAt());
    }

    public function testATokenIsExpiredOnlyAfterItsExpiry(): void
    {
        $now = new \DateTimeImmutable(self::NOW);
        $token = new ApiToken(new User(), 'secret', false, $now);

        self::assertFalse($token->isExpired($now->modify('+12 hours')));
        self::assertTrue($token->isExpired($now->modify('+12 hours +1 second')));
    }
}
