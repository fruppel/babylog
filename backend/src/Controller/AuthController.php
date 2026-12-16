<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Payload;
use App\Entity\ApiToken;
use App\Entity\User;
use App\Repository\ApiTokenRepository;
use App\Repository\UserRepository;
use App\Security\ApiTokenAuthenticator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Registration and sign-in by e-mail address and password, handing out bearer tokens (see
 * ApiToken). Nothing is mailed: there is no confirmation and no reset link yet.
 *
 * Both take `remember`: true is "Angemeldet bleiben", a year from the last use; anything else is a
 * session the browser forgets with the tab.
 */
final class AuthController extends AbstractController
{
    public const MIN_PASSWORD_LENGTH = 8;

    public function __construct(
        private readonly UserPasswordHasherInterface $hasher,
        private readonly UserRepository $users,
        private readonly ApiTokenRepository $tokens,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** Signs the new account in straight away: the next screen is "add your baby", not a login form. */
    #[Route('/api/auth/register', name: 'auth_register', methods: ['POST'])]
    public function register(Request $request): JsonResponse
    {
        [$email, $password, $remember] = $this->credentials($request);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->json(['error' => 'Bitte eine gültige E-Mail-Adresse angeben.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            return $this->json(['error' => sprintf('Das Passwort muss mindestens %d Zeichen lang sein.', self::MIN_PASSWORD_LENGTH)], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($this->users->findByEmail($email) !== null) {
            return $this->json(['error' => 'Diese E-Mail-Adresse ist bereits registriert.'], Response::HTTP_CONFLICT);
        }

        $user = new User();
        $user->setEmail($email);
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->em->persist($user);

        return $this->json($this->signIn($user, $remember), Response::HTTP_CREATED);
    }

    #[Route('/api/auth/login', name: 'auth_login', methods: ['POST'])]
    public function login(Request $request): JsonResponse
    {
        [$email, $password, $remember] = $this->credentials($request);

        $user = $this->users->findByEmail($email);
        if ($user === null || !$this->hasher->isPasswordValid($user, $password)) {
            return $this->json(['error' => 'E-Mail-Adresse oder Passwort ist falsch.'], Response::HTTP_UNAUTHORIZED);
        }

        return $this->json($this->signIn($user, $remember));
    }

    /** Only this device: the other parent's phone, and this person's other devices, stay signed in. */
    #[Route('/api/auth/logout', name: 'auth_logout', methods: ['POST'])]
    public function logout(Request $request): JsonResponse
    {
        $apiToken = $this->tokens->findByToken((string) ApiTokenAuthenticator::bearer($request));
        if ($apiToken !== null) {
            $this->em->remove($apiToken);
            $this->em->flush();
        }

        return $this->json(['message' => 'Abgemeldet.']);
    }

    #[Route('/api/auth/me', name: 'auth_me', methods: ['GET'])]
    public function me(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(Payload::user($user));
    }

    /** @return array{token: string, user: array<string, mixed>} */
    private function signIn(User $user, bool $remember): array
    {
        $now = new \DateTimeImmutable();
        $token = bin2hex(random_bytes(32));
        $this->em->persist(new ApiToken($user, $token, $remember, $now));
        $this->em->flush();
        $this->tokens->deleteExpiredOf($user, $now);

        return ['token' => $token, 'user' => Payload::user($user)];
    }

    /** @return array{string, string, bool} */
    private function credentials(Request $request): array
    {
        try {
            $data = $request->toArray();
        } catch (\Throwable) {
            $data = [];
        }

        return [trim((string) ($data['email'] ?? '')), (string) ($data['password'] ?? ''), ($data['remember'] ?? false) === true];
    }
}
