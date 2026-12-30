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
     * both days it touches. Bottles and pumping have no length, so one at exactly $from needs its own condition.
     *
     * @return list<Feeding>
     */
    public function between(Baby $baby, ?string $type, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $qb = $this->createQueryBuilder('f')
            ->where('f.baby = :baby')
            ->andWhere('f.endedAt IS NOT NULL')
            ->andWhere('f.startedAt < :to')
            ->andWhere('f.endedAt > :from OR f.startedAt >= :from')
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

    /**
     * The side to offer first: the other one than the baby was last fed on. With the baby's
     * pumpingSetsNextSide, pumping one side counts the same: the other has had the longest to fill
     * up. Pumping both sides says nothing about which, so the entry before it still decides.
     */
    public function nextSideOf(Baby $baby): ?string
    {
        $qb = $this->createQueryBuilder('f')
            ->where('f.baby = :baby')
            ->setParameter('baby', $baby)
            ->setParameter('breast', Feeding::TYPE_BREAST)
            ->orderBy('f.startedAt', 'DESC')
            ->addOrderBy('f.id', 'DESC')
            ->setMaxResults(1);

        if ($baby->doesPumpingSetNextSide()) {
            $qb->andWhere('f.type = :breast OR f.pumpedSides IN (:oneSide)')->setParameter('oneSide', Feeding::SIDES);
        } else {
            $qb->andWhere('f.type = :breast');
        }
        $last = $qb->getQuery()->getOneOrNullResult();

        return match ($last?->getPumpedSides() ?? $last?->getLastSide()) {
            Feeding::LEFT => Feeding::RIGHT,
            Feeding::RIGHT => Feeding::LEFT,
            default => null,
        };
    }

    /** The last time the baby ate, whichever way; pumping is not eating. */
    public function lastMealOf(Baby $baby): ?Feeding
    {
        return $this->createQueryBuilder('f')
            ->where('f.baby = :baby')
            ->andWhere('f.endedAt IS NOT NULL')
            ->andWhere('f.type IN (:meals)')
            ->setParameter('baby', $baby)
            ->setParameter('meals', Feeding::MEALS)
            ->orderBy('f.startedAt', 'DESC')
            ->addOrderBy('f.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<Feeding> finished ones of every type started from $since on, newest first */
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
