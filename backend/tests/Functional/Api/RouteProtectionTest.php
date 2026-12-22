<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Tests\Functional\ApiTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Asks the router which routes exist under /api and checks each one against an exact list of the
 * few that may answer without a user's token.
 *
 * Driven by the router rather than written per endpoint, because the defect it guards against is an
 * omission: a new controller whose path the access rules do not cover is reachable by anyone, and
 * nobody writes a test for the endpoint they forgot. This one covers routes that do not exist yet.
 * Another public route has to be added to the list below deliberately — that is the point.
 */
final class RouteProtectionTest extends ApiTestCase
{
    /**
     * Registration and login must work without a token, or nobody could ever obtain one.
     * /api/health is what CI and the deploy ask whether the app is up. The button route takes a
     * ButtonToken, which ButtonController checks itself (ButtonTest covers refusing without one).
     */
    private const PUBLIC_ROUTES = [
        'POST /api/auth/register',
        'POST /api/auth/login',
        'GET /api/health',
        'POST /api/button/diapers',
    ];

    /** The body ApiEntryPoint sends. Its presence is what proves the firewall answered. */
    private const REFUSED_BY_FIREWALL = 'Authentication required.';

    public function testEveryApiRouteOutsideTheAllowListRefusesAnonymousRequests(): void
    {
        $checked = 0;

        foreach ($this->apiRoutes() as $signature => [$method, $path]) {
            if (in_array($signature, self::PUBLIC_ROUTES, true)) {
                continue;
            }
            // A route with a placeholder is requested with an id in it, so the router matches it.
            $path = preg_replace('/\{[^}]+\}/', '1', $path);

            $this->client->request($method, $path, [], [], ['CONTENT_TYPE' => 'application/json'], '{}');

            self::assertSame(401, $this->statusCode(), sprintf('%s is reachable without a token.', $signature));
            self::assertSame(
                self::REFUSED_BY_FIREWALL,
                $this->decode()['error'] ?? null,
                sprintf('%s answered 401, but not from the firewall — the controller ran.', $signature),
            );

            ++$checked;
        }

        // Without this the test would also pass if the router returned nothing at all.
        self::assertGreaterThanOrEqual(20, $checked, 'far fewer protected API routes than expected');
    }

    public function testTheAllowListedRoutesReachTheirController(): void
    {
        foreach (self::PUBLIC_ROUTES as $signature) {
            [$method, $path] = explode(' ', $signature);

            $this->client->request($method, $path, [], [], ['CONTENT_TYPE' => 'application/json'], '{}');

            // Not "is 200": login answers 401 for the empty credentials sent here, and register 422.
            // What distinguishes reachable from blocked is who wrote the body, so that is what is
            // checked — otherwise moving a route behind the firewall would go unnoticed.
            self::assertNotSame(
                self::REFUSED_BY_FIREWALL,
                $this->decode()['error'] ?? null,
                sprintf('%s is listed as public but the firewall refused it.', $signature),
            );
        }
    }

    public function testAdminRoutesRefuseAnOrdinaryUser(): void
    {
        $token = $this->signedIn();
        $checked = 0;

        foreach ($this->apiRoutes() as $signature => [$method, $path]) {
            if (!str_starts_with($path, '/api/admin/')) {
                continue;
            }
            $this->send($method, preg_replace('/\{[^}]+\}/', '1', $path), [], $token);

            self::assertSame(403, $this->statusCode(), sprintf('%s is reachable without ROLE_ADMIN.', $signature));
            ++$checked;
        }

        self::assertGreaterThanOrEqual(3, $checked, 'fewer admin routes than expected');
    }

    public function testTheAllowListHasNoEntriesForRoutesThatNoLongerExist(): void
    {
        // The other direction: a route that is deleted or renamed leaves a stale entry above, and the
        // list would then permit something by a name nothing answers to.
        $existing = array_keys($this->apiRoutes());

        foreach (self::PUBLIC_ROUTES as $signature) {
            self::assertContains($signature, $existing, sprintf('%s is allow-listed but does not exist.', $signature));
        }
    }

    /**
     * Every method/path pair the router knows below /api.
     *
     * @return array<string,array{string,string}>
     */
    private function apiRoutes(): array
    {
        $router = static::getContainer()->get(RouterInterface::class);
        $routes = [];

        foreach ($router->getRouteCollection() as $route) {
            $path = $route->getPath();

            if (!str_starts_with($path, '/api')) {
                continue;
            }

            // A route without declared methods answers all of them; GET is enough to reach it.
            foreach ($route->getMethods() ?: ['GET'] as $method) {
                $routes[$method . ' ' . $path] = [$method, $path];
            }
        }

        return $routes;
    }
}
