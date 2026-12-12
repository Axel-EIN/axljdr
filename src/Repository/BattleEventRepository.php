<?php

namespace App\Repository;

use App\Entity\Battle;
use App\Entity\BattleEvent;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method BattleEvent|null find($id, $lockMode = null, $lockVersion = null)
 * @method BattleEvent|null findOneBy(array $criteria, array $orderBy = null)
 * @method BattleEvent[]    findAll()
 * @method BattleEvent[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class BattleEventRepository extends ServiceEntityRepository
{
    private const PAGE = 200;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BattleEvent::class);
    }

    public function findAfter(Battle $battle, int $after): array
    {
        $events = $this->createQueryBuilder('e')
            ->andWhere('e.battle = :battle')
            ->andWhere('e.id > :after')
            ->setParameter('battle', $battle)
            ->setParameter('after', $after)
            ->orderBy('e.id', $after === 0 ? 'DESC' : 'ASC')
            ->setMaxResults(self::PAGE)
            ->getQuery()
            ->getResult();

        return $after === 0 ? array_reverse($events) : $events;
    }

    public function lastId(Battle $battle): int
    {
        return (int) $this->createQueryBuilder('e')
            ->select('MAX(e.id)')
            ->andWhere('e.battle = :battle')
            ->setParameter('battle', $battle)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
