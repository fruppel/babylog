<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ApiToken;
use App\Entity\ButtonToken;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ButtonToken>
 */
class ButtonTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ButtonToken::class);
    }

    public function findByToken(string $token): ?ButtonToken
    {
        return $token === '' ? null : $this->findOneBy(['tokenHash' => ApiToken::hash($token)]);
    }
}
