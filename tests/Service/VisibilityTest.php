<?php

namespace App\Tests\Service;

use App\Entity\Access;
use App\Entity\Lieu;
use App\Entity\PlanMarker;
use App\Repository\UnlockRepository;
use App\Service\CurrentChapter;
use App\Service\CurrentPlayer;
use App\Service\Visibility;
use PHPUnit\Framework\TestCase;

class VisibilityTest extends TestCase
{
    public function testGameMasterReadsEveryLocation(): void
    {
        $visibility = $this->visibility(true);

        $this->assertTrue($visibility->isReadable($this->location(1, Access::SECRET)));
        $this->assertTrue($visibility->isReadable($this->location(2, Access::LOCKED)));
    }

    public function testGameMasterExploresOnlyPublicOrUnlockedLocations(): void
    {
        $visibility = $this->visibility(true, ['location' => [3 => new \DateTime()]]);

        $this->assertTrue($visibility->isExplored($this->location(1, Access::PUBLIC)));
        $this->assertFalse($visibility->isExplored($this->location(2, Access::LOCKED)));
        $this->assertTrue($visibility->isExplored($this->location(3, Access::LOCKED)));
        $this->assertFalse($visibility->isExplored($this->location(4, Access::SECRET)));
        $this->assertFalse($visibility->isExplored($this->location(5, Access::COMMON)));
    }

    public function testPlayerExploresWhatTheyRead(): void
    {
        $visibility = $this->visibility(false, ['location' => [3 => new \DateTime()]]);

        foreach ([[1, Access::PUBLIC], [2, Access::LOCKED], [3, Access::LOCKED], [4, Access::SECRET]] as [$id, $access]) {
            $location = $this->location($id, $access);
            $this->assertSame($visibility->isReadable($location), $visibility->isExplored($location));
        }
    }

    public function testGameMasterSeesUnseenOnlyWhatPlayersDoNotSee(): void
    {
        $visibility = $this->visibility(true);

        $this->assertTrue($visibility->isUnseen($this->location(1, Access::SECRET)));
        $this->assertTrue($visibility->isUnseen($this->location(2, Access::COMMON)));
        $this->assertFalse($visibility->isUnseen($this->location(3, Access::LOCKED)));
        $this->assertFalse($visibility->isUnseen($this->location(4, Access::PUBLIC)));
    }

    public function testGameMasterDoesNotSeeUnseenACommonRevealedByTheCurrentChapter(): void
    {
        $visibility = $this->visibility(true, [], true);

        $this->assertFalse($visibility->isUnseen($this->location(1, Access::COMMON)));
        $this->assertTrue($visibility->isUnseen($this->location(2, Access::COMMON)->setManualUnlock(true)));
        $this->assertTrue($visibility->isUnseen($this->location(3, Access::SECRET)));
    }

    public function testMapSpotIsTheLocationWhenItIsPlaced(): void
    {
        $location = $this->location(1, Access::SECRET)->setLocX('10')->setLocY('20');

        $this->assertSame($location, $this->visibility(false)->mapSpot($location));
    }

    public function testMapSpotIsTheListedPlacedAncestor(): void
    {
        $region = $this->location(1, Access::PUBLIC)->setLocX('10')->setLocY('20');
        $location = $this->location(2, Access::PUBLIC)->setParent($this->location(3, Access::PUBLIC)->setParent($region));

        $this->assertSame($region, $this->visibility(false)->mapSpot($location));
        $this->assertNull($this->visibility(false)->mapSpot($this->location(4, Access::PUBLIC)));
    }

    public function testMapSpotHidesAnAncestorThePlayerDoesNotList(): void
    {
        $region = $this->location(1, Access::SECRET)->setLocX('10')->setLocY('20');
        $location = $this->location(2, Access::PUBLIC)->setParent($region);

        $this->assertNull($this->visibility(false)->mapSpot($location));
        $this->assertSame($region, $this->visibility(true)->mapSpot($location));
    }

    public function testOnlyTheGameMasterSeesGmOnlyMarkers(): void
    {
        $marker = new PlanMarker();
        $secret = (new PlanMarker())->setGmOnly(true);

        $this->assertTrue($this->visibility(false)->isMarkerShown($marker));
        $this->assertFalse($this->visibility(false)->isMarkerShown($secret));
        $this->assertTrue($this->visibility(true)->isMarkerShown($secret));
    }

    private function visibility(bool $gameMaster, array $unlocks = [], bool $revealed = false): Visibility
    {
        $player = $this->createMock(CurrentPlayer::class);
        $player->method('seesAll')->willReturn($gameMaster);

        $repository = $this->createMock(UnlockRepository::class);
        $repository->method('mapForCharacter')->willReturn($unlocks);
        $repository->method('findUnlockedIds')->willReturn([]);

        $chapter = $this->createMock(CurrentChapter::class);
        $chapter->method('isRevealed')->willReturn($revealed);

        return new Visibility($player, $repository, $chapter);
    }

    private function location(int $id, int $access): Lieu
    {
        $location = (new Lieu())->setAccess($access);
        (new \ReflectionProperty(Lieu::class, 'id'))->setValue($location, $id);

        return $location;
    }
}
