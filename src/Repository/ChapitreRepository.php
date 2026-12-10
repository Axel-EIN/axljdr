<?php

namespace App\Repository;

use App\Entity\Chapitre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method Chapitre|null find($id, $lockMode = null, $lockVersion = null)
 * @method Chapitre|null findOneBy(array $criteria, array $orderBy = null)
 * @method Chapitre[]    findAll()
 * @method Chapitre[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ChapitreRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Chapitre::class);
    }

    public function findPrevious($saisonParentID, $numeroChapitreCourant) {
        return $this->createQueryBuilder('c')
            ->andWhere('c.saisonParent = :value_saisonParent')
            ->andWhere('c.numero = :value_numero')
            ->setParameter('value_saisonParent', $saisonParentID)
            ->setParameter('value_numero', $numeroChapitreCourant-1)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }

    public function findNext($saisonParentID, $numeroChapitreCourant) {
        return $this->createQueryBuilder('c')
            ->andWhere('c.saisonParent = :value_saisonParent')
            ->andWhere('c.numero = :value_numero')
            ->setParameter('value_saisonParent', $saisonParentID)
            ->setParameter('value_numero', $numeroChapitreCourant+1)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }

    public function countChapitres() {
        return $this->createQueryBuilder('c')
            ->select('count(c.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findCitations(): array
    {
        return $this->createQueryBuilder('chapter')
            ->select('chapter.citation')
            ->where('chapter.citation IS NOT NULL')
            ->orderBy('chapter.id')
            ->getQuery()
            ->getSingleColumnResult();
    }

    public function findOpenIds(): array
    {
        return $this->createQueryBuilder('chapter')
            ->select('chapter.id')
            ->where('chapter.closed = false')
            ->getQuery()
            ->getSingleColumnResult();
    }

    public function unfeatureOthers(Chapitre $chapter): void
    {
        $this->createQueryBuilder('chapter')
            ->update()
            ->set('chapter.featured', ':featured')
            ->where('chapter.id <> :id')
            ->setParameter('featured', false)
            ->setParameter('id', $chapter->getId())
            ->getQuery()
            ->execute();
    }
}
