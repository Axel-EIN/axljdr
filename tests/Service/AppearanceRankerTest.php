<?php

namespace App\Tests\Service;

use App\Entity\Lieu;
use App\Repository\ParticipationRepository;
use App\Repository\SceneRepository;
use App\Service\AppearanceRanker;
use PHPUnit\Framework\TestCase;

class AppearanceRankerTest extends TestCase
{
    public function testLocationsFollowTheirLastSceneThenKeepTheirOrder(): void
    {
        $unseen = $this->location(1);
        $old = $this->location(2);
        $otherUnseen = $this->location(3);
        $recent = $this->location(4);

        $scenes = $this->createMock(SceneRepository::class);
        $scenes->method('findLocationAppearanceRanks')->willReturn([4 => 0, 2 => 1]);
        $ranker = new AppearanceRanker($this->createMock(ParticipationRepository::class), $scenes);

        $this->assertSame([$recent, $old, $unseen, $otherUnseen], $ranker->sortLocations([$unseen, $old, $otherUnseen, $recent]));
    }

    private function location(int $id): Lieu
    {
        $location = new Lieu();
        (new \ReflectionProperty(Lieu::class, 'id'))->setValue($location, $id);

        return $location;
    }
}
