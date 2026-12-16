<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Baby;
use App\Entity\DiaperChange;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DiaperChange>
 */
class DiaperChangeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DiaperChange::class);
    }

    /** @return list<DiaperChange> newest first */
    public function latestOf(Baby $baby, int $limit = 100): array
    {
        return $this->createQueryBuilder('e')
            ->where('e.baby = :baby')
            ->setParameter('baby', $baby)
            ->orderBy('e.changedAt', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function lastOf(Baby $baby): ?DiaperChange
    {
        return $this->latestOf($baby, 1)[0] ?? null;
    }

    /** @return list<DiaperChange> from $since on, newest first */
    public function since(Baby $baby, \DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('e')
            ->where('e.baby = :baby')
            ->andWhere('e.changedAt >= :since')
            ->setParameter('baby', $baby)
            ->setParameter('since', $since)
            ->orderBy('e.changedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
