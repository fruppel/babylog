<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\ApiEntryPoint;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The entry point is what an unauthenticated request to a protected route ends up at. Symfony's
 * default sends a redirect to a login form, which a single-page app receives as a 200 with HTML —
 * so the failure this guards against does not look like a failure at the caller.
 */
final class ApiEntryPointTest extends TestCase
{
    public function testItAnswersUnauthorizedAsJson(): void
    {
        $response = (new ApiEntryPoint())->start(Request::create('/api/auth/me'));

        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertSame(['error' => 'Authentication required.'], json_decode((string) $response->getContent(), true));
    }

    public function testItDoesNotRedirect(): void
    {
        $response = (new ApiEntryPoint())->start(Request::create('/api/auth/me'));

        self::assertFalse($response->isRedirection());
    }
}
