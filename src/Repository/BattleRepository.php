<?php

namespace App\Repository;

use App\Entity\Battle;
use Doctrine\DBAL\LockMode;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method Battle|null find($id, $lockMode = null, $lockVersion = null)
 * @method Battle|null findOneBy(array $criteria, array $orderBy = null)
 * @method Battle[]    findAll()
 * @method Battle[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class BattleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Battle::class);
    }

    public function findLive(): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.status IN (:live)')
            ->setParameter('live', [Battle::STATUS_STARTED, Battle::STATUS_PAUSED])
            ->orderBy('b.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findLiveFor(array $characterIds): array
    {
        if (empty($characterIds)) {
            return [];
        }

        return $this->createQueryBuilder('b')
            ->innerJoin('b.combatants', 'c')
            ->andWhere('b.status IN (:live)')
            ->andWhere('c.personnage IN (:ids)')
            ->setParameter('live', [Battle::STATUS_STARTED, Battle::STATUS_PAUSED])
            ->setParameter('ids', $characterIds)
            ->orderBy('b.id', 'DESC')
            ->distinct()
            ->getQuery()
            ->getResult();
    }

    public function lock(int $id): ?Battle
    {
        return $this->getEntityManager()->find(Battle::class, $id, LockMode::PESSIMISTIC_WRITE);
    }
}
