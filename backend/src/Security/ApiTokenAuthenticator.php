<?php

declare(strict_types=1);

namespace App\Security;

use App\Repository\UserRepository;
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
 * Bearer tokens, as in culivo, but sliding: a token lives TOKEN_LIFETIME from its last use rather
 * than from login. A baby tracker is opened at three in the morning with one hand; being signed out
 * there because a day has passed is the wrong trade. The expiry is pushed forward at most once a
 * day, so this does not write on every request.
 */
class ApiTokenAuthenticator extends AbstractAuthenticator
{
    public const TOKEN_LIFETIME = '+30 days';
    private const EXTEND_WHEN_BELOW = '+29 days';

    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        $header = $request->headers->get('Authorization', '');

        return str_starts_with($header, 'Bearer ');
    }

    public function authenticate(Request $request): Passport
    {
        $token = substr($request->headers->get('Authorization', ''), 7);

        return new SelfValidatingPassport(
            new UserBadge($token, function (string $token) {
                $user = $token === '' ? null : $this->userRepository->findOneBy(['apiToken' => $token]);
                $now = new \DateTimeImmutable();

                if ($user === null) {
                    throw new CustomUserMessageAuthenticationException('Invalid token.');
                }
                if ($user->getApiTokenExpiresAt() === null || $user->getApiTokenExpiresAt() < $now) {
                    throw new CustomUserMessageAuthenticationException('Token expired.');
                }
                if ($user->getApiTokenExpiresAt() < $now->modify(self::EXTEND_WHEN_BELOW)) {
                    $user->setApiTokenExpiresAt($now->modify(self::TOKEN_LIFETIME));
                    $this->em->flush();
                }

                return $user;
            })
        );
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
