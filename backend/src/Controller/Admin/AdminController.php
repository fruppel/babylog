<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Api\Input;
use App\Api\Payload;
use App\Entity\Baby;
use App\Entity\DiaperChange;
use App\Entity\Feeding;
use App\Entity\User;
use App\Entity\WeightEntry;
use App\Repository\BabyRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * The admin panel's API. Guarded by `^/api/admin/` → ROLE_ADMIN in security.yaml.
 *
 * Admins see accounts and babies, never the entries: how often someone's child was fed is nobody
 * else's business, so the admin screens show counts only.
 */
final class AdminController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly BabyRepository $babies,
    ) {
    }

    #[Route('/api/admin/stats', name: 'admin_stats', methods: ['GET'])]
    public function stats(): JsonResponse
    {
        $count = fn (string $class) => $this->em->getRepository($class)->count([]);
        $since = new \DateTimeImmutable('-7 days');

        return $this->json([
            'users' => $count(User::class),
            'babies' => $count(Baby::class),
            // Shown as "Mahlzeiten", which pumping is not.
            'feedings' => $this->em->getRepository(Feeding::class)->count(['type' => Feeding::MEALS]),
            'diapers' => $count(DiaperChange::class),
            'weights' => $count(WeightEntry::class),
            'newUsers7d' => (int) $this->em->createQuery('SELECT COUNT(u.id) FROM App\Entity\User u WHERE u.createdAt >= :since')
                ->setParameter('since', $since)->getSingleScalarResult(),
            'activeBabies7d' => (int) $this->em->createQuery('SELECT COUNT(DISTINCT IDENTITY(f.baby)) FROM App\Entity\Feeding f WHERE f.startedAt >= :since')
                ->setParameter('since', $since)->getSingleScalarResult(),
        ]);
    }

    #[Route('/api/admin/users', name: 'admin_users', methods: ['GET'])]
    public function users(): JsonResponse
    {
        $babyCounts = [];
        foreach ($this->babies->findAll() as $baby) {
            foreach ($baby->getCaregivers() as $caregiver) {
                $babyCounts[$caregiver->getId()] = ($babyCounts[$caregiver->getId()] ?? 0) + 1;
            }
        }

        return $this->json(['users' => array_map(static fn (User $user) => [
            ...Payload::user($user),
            'createdAt' => Payload::time($user->getCreatedAt()),
            'babies' => $babyCounts[$user->getId()] ?? 0,
        ], $this->users->newestFirst())]);
    }

    /** Grants or revokes admin. Not on yourself: that is how an installation loses its last admin. */
    #[Route('/api/admin/users/{id}', name: 'admin_users_update', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function updateUser(#[CurrentUser] User $me, int $id, Request $request): JsonResponse
    {
        $user = $this->users->find($id) ?? throw new NotFoundHttpException('Konto nicht gefunden.');
        $input = Input::of($request);

        if ($input->has('admin')) {
            if ($user === $me) {
                return $this->json(['error' => 'Die eigenen Admin-Rechte können nicht geändert werden.'], Response::HTTP_CONFLICT);
            }
            $user->setAdmin($input->bool('admin', 'Admin'));
        }
        $this->em->flush();

        return $this->json([...Payload::user($user), 'createdAt' => Payload::time($user->getCreatedAt())]);
    }

    #[Route('/api/admin/babies', name: 'admin_babies', methods: ['GET'])]
    public function babies(): JsonResponse
    {
        $counts = [];
        foreach ([Feeding::class => 'feedings', DiaperChange::class => 'diapers', WeightEntry::class => 'weights'] as $class => $key) {
            $qb = $this->em->createQueryBuilder()->select('IDENTITY(e.baby) AS baby', 'COUNT(e.id) AS n')->from($class, 'e')->groupBy('e.baby');
            if ($class === Feeding::class) {
                $qb->where('e.type IN (:meals)')->setParameter('meals', Feeding::MEALS);
            }
            $rows = $qb->getQuery()->getArrayResult();
            foreach ($rows as $row) {
                $counts[(int) $row['baby']][$key] = (int) $row['n'];
            }
        }

        return $this->json(['babies' => array_map(static fn (Baby $baby) => [
            ...Payload::baby($baby),
            'createdAt' => Payload::time($baby->getCreatedAt()),
            'feedings' => $counts[$baby->getId()]['feedings'] ?? 0,
            'diapers' => $counts[$baby->getId()]['diapers'] ?? 0,
            'weights' => $counts[$baby->getId()]['weights'] ?? 0,
        ], $this->babies->newestFirst())]);
    }
}
