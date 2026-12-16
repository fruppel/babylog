<?php

declare(strict_types=1);

namespace App\Security;

use App\Repository\ApiTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Bearer tokens, one ApiToken row per signed-in device; lifetimes and sliding live there.
 */
class ApiTokenAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private readonly ApiTokenRepository $tokens,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return self::bearer($request) !== null;
    }

    public function authenticate(Request $request): Passport
    {
        $token = (string) self::bearer($request);

        return new SelfValidatingPassport(
            new UserBadge($token, function (string $token) {
                $apiToken = $this->tokens->findByToken($token);
                $now = new \DateTimeImmutable();

                if ($apiToken === null) {
                    throw new CustomUserMessageAuthenticationException('Invalid token.');
                }
                if ($apiToken->isExpired($now)) {
                    throw new CustomUserMessageAuthenticationException('Token expired.');
                }
                if ($apiToken->slide($now)) {
                    $this->em->flush();
                }

                return $apiToken->getUser();
            })
        );
    }

    public static function bearer(Request $request): ?string
    {
        $header = $request->headers->get('Authorization', '');

        return str_starts_with($header, 'Bearer ') ? substr($header, 7) : null;
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new JsonResponse(['error' => $exception->getMessageKey()], Response::HTTP_UNAUTHORIZED);
    }
}
