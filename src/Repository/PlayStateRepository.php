<?php

namespace App\Repository;

use App\Entity\PlayState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class PlayStateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PlayState::class);
    }

    public function current(): PlayState
    {
        return $this->findOneBy([], ['id' => 'ASC']) ?? new PlayState();
    }

    public function currentVersion(): int
    {
        return (int) ($this->currentRow('p.version AS version')['version'] ?? 0);
    }

    public function isLive(): bool
    {
        $row = $this->currentRow('p.mode AS mode', 'IDENTITY(p.battle) AS battle');

        return $row !== null && PlayState::isLiveMode($row['mode'], $row['battle'] !== null);
    }

    public function shownBattleId(): ?int
    {
        $row = $this->currentRow('IDENTITY(p.battle) AS battle', 'p.paused AS paused');

        return $row === null || $row['battle'] === null || $row['paused'] ? null : (int) $row['battle'];
    }

    private function currentRow(string ...$select): ?array
    {
        return $this->createQueryBuilder('p')
            ->select($select)
            ->orderBy('p.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
