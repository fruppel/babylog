<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Baby;
use App\Entity\VitaminDDose;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<VitaminDDose>
 */
class VitaminDDoseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, VitaminDDose::class);
    }

    /** @return list<VitaminDDose> newest first */
    public function latestOf(Baby $baby, int $limit): array
    {
        return $this->createQueryBuilder('d')
            ->where('d.baby = :baby')
            ->setParameter('baby', $baby)
            ->orderBy('d.givenAt', 'DESC')
            ->addOrderBy('d.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /** The dose given from $since on — the browser's local midnight — if there is one. */
    public function givenSince(Baby $baby, \DateTimeImmutable $since): ?VitaminDDose
    {
        return $this->createQueryBuilder('d')
            ->where('d.baby = :baby')
            ->andWhere('d.givenAt >= :since')
            ->setParameter('baby', $baby)
            ->setParameter('since', $since)
            ->orderBy('d.givenAt', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
