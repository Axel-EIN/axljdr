<?php

namespace App\Repository;

use App\Entity\PlanMarker;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method PlanMarker|null find($id, $lockMode = null, $lockVersion = null)
 * @method PlanMarker|null findOneBy(array $criteria, array $orderBy = null)
 * @method PlanMarker[]    findAll()
 * @method PlanMarker[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class PlanMarkerRepository extends ServiceEntityRepository
{
  public function __construct(ManagerRegistry $registry)
  {
    parent::__construct($registry, PlanMarker::class);
  }
}
