<?php

namespace App\Tests\Service;

use App\Entity\FichePersonnage;
use App\Entity\Personnage;
use App\Entity\Ring;
use App\Repository\PersonnageRepository;
use App\Service\CharacterStats;
use App\Service\XpRanker;
use App\Tests\EntityFactoryTrait;
use PHPUnit\Framework\TestCase;

class XpRankerTest extends TestCase
{
    use EntityFactoryTrait;

    private XpRanker $ranker;

    protected function setUp(): void
    {
        $this->ranker = new XpRanker($this->createMock(PersonnageRepository::class));
    }

    public function testStatusWithoutSheet(): void
    {
        $status = $this->ranker->statusOf($this->characterWith());

        $this->assertNull($status['maxHp']);
        $this->assertNull($status['hp']);
        $this->assertNull($status['woundLevel']);
        $this->assertSame(1, $status['rank']);
    }

    public function testStatusAddsTheHealthOfTheSheet(): void
    {
        $sheet = $this->sheet(11);

        $this->assertSame(CharacterStats::healthOf($sheet) + ['rank' => 1], $this->ranker->statusOf($this->characterWith($sheet)));
    }

    public function testStatusGivesRank(): void
    {
        $sheet = $this->sheet(0)->setCreationExp(140);

        $this->assertSame(3, $this->ranker->statusOf($this->characterWith($sheet))['rank']);
    }

    private function sheet(int $wounds): FichePersonnage
    {
        $sheet = new FichePersonnage();

        foreach (array_keys(Ring::TRAIT_LABELS) as $trait) {
            $sheet->{'set' . ucfirst($trait)}(2);
        }

        return $sheet->setWoundsTaken($wounds);
    }

    private function characterWith(?FichePersonnage $sheet = null): Personnage
    {
        $character = $this->newCharacter();

        if ($sheet !== null) {
            $character->setFichePersonnage($sheet);
        }

        return $character;
    }
}
