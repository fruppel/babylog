<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Baby;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Baby>
 */
class BabyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Baby::class);
    }

    /** @return list<Baby> the babies $user looks after, oldest first */
    public function caredForBy(User $user): array
    {
        return $this->createQueryBuilder('b')
            ->innerJoin('b.caregivers', 'c')
            ->where('c = :user')
            ->setParameter('user', $user)
            ->orderBy('b.birthDate', 'ASC')
            ->addOrderBy('b.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** One of $user's babies, or null — also for a baby that exists but is someone else's. */
    public function findOf(User $user, int $id): ?Baby
    {
        $baby = $this->find($id);

        return $baby !== null && $baby->isCaredForBy($user) ? $baby : null;
    }

    /** @return list<Baby> newest first */
    public function newestFirst(): array
    {
        return $this->findBy([], ['id' => 'DESC']);
    }
}
