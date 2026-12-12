<?php

namespace App\Repository;

use App\Entity\Lieu;
use App\Entity\Stage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class StageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Stage::class);
    }

    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('s')
            ->leftJoin('s.location', 'l')
            ->addSelect('l')
            ->orderBy('s.position', 'ASC')
            ->addOrderBy('s.title', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findByLocation(Lieu $location): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.location = :location')
            ->setParameter('location', $location)
            ->orderBy('s.position', 'ASC')
            ->addOrderBy('s.title', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function nextPosition(): int
    {
        return (int) $this->createQueryBuilder('s')
            ->select('MAX(s.position)')
            ->getQuery()
            ->getSingleScalarResult() + 1;
    }
}
