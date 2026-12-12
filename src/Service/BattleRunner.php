<?php

namespace App\Service;

use App\Entity\Battle;
use App\Repository\BattleRepository;
use Doctrine\ORM\EntityManagerInterface;

class BattleRunner
{
    private $entityManager;
    private $battleRepository;

    public function __construct(EntityManagerInterface $entityManager, BattleRepository $battleRepository)
    {
        $this->entityManager = $entityManager;
        $this->battleRepository = $battleRepository;
    }

    public function run(int $id, callable $apply): ?Battle
    {
        $this->entityManager->beginTransaction();

        try {
            $battle = $this->battleRepository->lock($id);

            if ($battle === null) {
                $this->entityManager->rollback();

                return null;
            }

            $apply($battle);
            $this->entityManager->flush();
            $this->entityManager->commit();
        } catch (\Throwable $exception) {
            $this->entityManager->rollback();

            throw $exception;
        }

        return $battle;
    }
}
