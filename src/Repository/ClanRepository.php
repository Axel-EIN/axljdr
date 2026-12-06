<?php

namespace App\Repository;

use App\Entity\Clan;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method Clan|null find($id, $lockMode = null, $lockVersion = null)
 * @method Clan|null findOneBy(array $criteria, array $orderBy = null)
 * @method Clan[]    findAll()
 * @method Clan[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ClanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Clan::class);
    }

    public function findAll(): array
    {
        return $this->findAllSorted();
    }

    public function findAllSorted(): array
    {
        return $this->createQueryBuilder('c')
            ->addOrderBy('c.type', 'ASC')
            ->addOrderBy('c.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findByTypes(array $types)
    {
        return $this->findBy(array("type" => $types), array('nom' => 'ASC'));
    }

    public function findWithCitation(): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.citation IS NOT NULL')
            ->andWhere("c.citation <> ''")
            ->orderBy('c.id')
            ->getQuery()
            ->getResult();
    }

    public function countClans() {
        return $this->createQueryBuilder('c')
            ->select('count(c.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
