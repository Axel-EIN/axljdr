<?php

namespace App\Repository;

use App\Entity\Classe;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method Classe|null find($id, $lockMode = null, $lockVersion = null)
 * @method Classe|null findOneBy(array $criteria, array $orderBy = null)
 * @method Classe[]    findAll()
 * @method Classe[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ClasseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Classe::class);
    }

    public function findAllExceptOne($id)
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.id != :value_id')
            ->setParameter('value_id', $id)
            ->getQuery()
            ->getResult();
    }

    public function findCitations(): array
    {
        return $this->createQueryBuilder('c')
            ->select('c.nom', 'c.citation')
            ->where('c.citation IS NOT NULL')
            ->andWhere("c.citation <> ''")
            ->orderBy('c.id')
            ->getQuery()
            ->getArrayResult();
    }

    public function countClasses(): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('count(c.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
