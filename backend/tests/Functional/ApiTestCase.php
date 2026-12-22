<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Baby;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Shared setup for the functional suite.
 *
 * Every table is emptied before each test rather than fixtures being given unique names: "e-mail
 * already registered" and "a feeding is already running" are real answers of this API, so what one
 * test leaves behind changes what the next one sees.
 *
 * The database is a separate one by construction, not by convention: `dbname_suffix` in
 * config/packages/doctrine.yaml appends `_test`, so the dev database cannot be the one that gets
 * emptied here even though both are reached through the same DATABASE_URL.
 */
abstract class ApiTestCase extends WebTestCase
{
    /** Children first, so the foreign keys never object. */
    private const TABLES = ['api_token', 'button_token', 'feeding', 'diaper_change', 'weight_entry', 'baby_caregiver', 'imported_record', 'vitamin_d_dose', 'baby', 'app_user'];

    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        foreach (self::TABLES as $table) {
            $this->em->getConnection()->executeStatement("DELETE FROM {$table}");
        }
    }

    /** @param list<string> $roles */
    protected function createUser(
        string $email = 'user@example.com',
        string $password = 'correct-horse',
        array $roles = [],
    ): User {
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $user = new User();
        $user->setEmail($email);
        $user->setRoles($roles);
        $user->setPassword($hasher->hashPassword($user, $password));

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    protected function createBaby(User $caregiver, string $name = 'Mia', string $birthDate = '2026-11-01'): Baby
    {
        $baby = new Baby($name, new \DateTimeImmutable($birthDate), $caregiver);
        $this->em->persist($baby);
        $this->em->flush();

        return $baby;
    }

    /**
     * Through the real login endpoint, so a token used in a test is one the application actually
     * hands out — a hand-written one would keep passing if login stopped issuing them.
     */
    protected function tokenFor(string $email, string $password = 'correct-horse'): string
    {
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => $password]);

        return $this->decode()['token'];
    }

    /** A new account with a token: the usual start of a test about the app itself. */
    protected function signedIn(string $email = 'user@example.com'): string
    {
        $this->createUser($email);

        return $this->tokenFor($email);
    }

    /** @param array<string,mixed>|null $payload */
    protected function send(string $method, string $uri, ?array $payload = null, ?string $token = null): void
    {
        $headers = ['CONTENT_TYPE' => 'application/json'];

        if ($token !== null) {
            $headers['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }

        $this->client->request(
            $method,
            $uri,
            [],
            [],
            $headers,
            $payload === null ? '' : json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }

    /** @param array<string,mixed> $payload */
    protected function postJson(string $uri, array $payload = [], ?string $token = null): void
    {
        $this->send('POST', $uri, $payload, $token);
    }

    protected function getJson(string $uri, ?string $token = null): void
    {
        $this->send('GET', $uri, null, $token);
    }

    /**
     * Reads an entity back from the database as it stands now.
     *
     * Not EntityManager::refresh(): every request resets the manager, so an entity created before
     * one is detached afterwards and refresh() throws instead of answering. Clearing first also
     * rules out the opposite failure — the identity map handing back the object as the test left it,
     * which would let an endpoint that writes nothing pass.
     *
     * @template T of object
     *
     * @param T $entity
     *
     * @return T|null
     */
    protected function reload(object $entity): ?object
    {
        $id = $entity->getId();
        $this->em->clear();

        return $this->em->getRepository($entity::class)->find($id);
    }

    /** @return array<string,mixed> */
    protected function decode(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    protected function statusCode(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }
}
