<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Baby;
use App\Entity\Feeding;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Feeding>
 */
class FeedingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Feeding::class);
    }

    /** The feeding whose timer is running for $baby, if any. There is at most one. */
    public function runningOf(Baby $baby): ?Feeding
    {
        return $this->createQueryBuilder('f')
            ->where('f.baby = :baby')
            ->andWhere('f.endedAt IS NULL')
            ->setParameter('baby', $baby)
            ->orderBy('f.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<Feeding> finished ones, newest first */
    public function latestOf(Baby $baby, ?string $type = null, int $limit = 100): array
    {
        $qb = $this->createQueryBuilder('f')
            ->where('f.baby = :baby')
            ->andWhere('f.endedAt IS NOT NULL')
            ->setParameter('baby', $baby)
            ->orderBy('f.startedAt', 'DESC')
            ->addOrderBy('f.id', 'DESC')
            ->setMaxResults($limit);

        if ($type !== null) {
            $qb->andWhere('f.type = :type')->setParameter('type', $type);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Finished ones that overlap [$from, $to), oldest first — a feeding across midnight belongs to
     * both days it touches.
     *
     * @return list<Feeding>
     */
    public function between(Baby $baby, ?string $type, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $qb = $this->createQueryBuilder('f')
            ->where('f.baby = :baby')
            ->andWhere('f.endedAt IS NOT NULL')
            ->andWhere('f.startedAt < :to')
            ->andWhere('f.endedAt > :from')
            ->setParameter('baby', $baby)
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('f.startedAt', 'ASC')
            ->addOrderBy('f.id', 'ASC');

        if ($type !== null) {
            $qb->andWhere('f.type = :type')->setParameter('type', $type);
        }

        return $qb->getQuery()->getResult();
    }

    public function lastOf(Baby $baby, ?string $type = null): ?Feeding
    {
        return $this->latestOf($baby, $type, 1)[0] ?? null;
    }

    /** @return list<Feeding> finished ones started from $since on, newest first */
    public function since(Baby $baby, \DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('f')
            ->where('f.baby = :baby')
            ->andWhere('f.endedAt IS NOT NULL')
            ->andWhere('f.startedAt >= :since')
            ->setParameter('baby', $baby)
            ->setParameter('since', $since)
            ->orderBy('f.startedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
