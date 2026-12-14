<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Baby;
use App\Entity\WeightEntry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WeightEntry>
 */
class WeightEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WeightEntry::class);
    }

    /** @return list<WeightEntry> newest first */
    public function latestOf(Baby $baby, int $limit = 100): array
    {
        return $this->createQueryBuilder('e')
            ->where('e.baby = :baby')
            ->setParameter('baby', $baby)
            ->orderBy('e.measuredAt', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function lastOf(Baby $baby): ?WeightEntry
    {
        return $this->latestOf($baby, 1)[0] ?? null;
    }

    /** @return list<WeightEntry> from $since on, newest first */
    public function since(Baby $baby, \DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('e')
            ->where('e.baby = :baby')
            ->andWhere('e.measuredAt >= :since')
            ->setParameter('baby', $baby)
            ->setParameter('since', $since)
            ->orderBy('e.measuredAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
