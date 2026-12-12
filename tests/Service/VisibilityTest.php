<?php

namespace App\Tests\Service;

use App\Entity\Access;
use App\Entity\PlanMarker;
use App\Repository\UnlockRepository;
use App\Service\CurrentChapter;
use App\Service\CurrentPlayer;
use App\Service\Visibility;
use App\Tests\EntityFactoryTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Security;

class VisibilityTest extends TestCase
{
    use EntityFactoryTrait;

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

    public function testReadableOnlyDropsWhatThePlayerListsWithoutReading(): void
    {
        $visibility = $this->visibility(false, ['location' => [3 => new \DateTime()]]);
        $public = $this->location(1, Access::PUBLIC);
        $locked = $this->location(2, Access::LOCKED);
        $unlocked = $this->location(3, Access::LOCKED);
        $secret = $this->location(4, Access::SECRET);

        $this->assertTrue($visibility->isListed($locked));
        $this->assertSame([$public, $unlocked], $visibility->readableOnly([5 => $public, 6 => $locked, 7 => $unlocked, 8 => $secret]));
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

    public function testGameMasterInPartyModeNoLongerSeesEverything(): void
    {
        [$visibility, $player] = $this->partyVisibility([]);
        $secret = $this->location(1, Access::SECRET);

        $this->assertTrue($visibility->isListed($secret));
        $player->asParty([$this->character(10)], function () use ($visibility, $secret) {
            $this->assertFalse($visibility->isListed($secret));
            $this->assertFalse($visibility->isReadable($secret));
        });
    }

    public function testPartyModeIsRestoredAfterAnExceptionDuringTheRender(): void
    {
        [$visibility, $player] = $this->partyVisibility([]);
        $secret = $this->location(1, Access::SECRET);

        try {
            $player->asParty([$this->character(10)], function () {
                throw new \RuntimeException('render');
            });
            $this->fail('The exception must reach the caller.');
        } catch (\RuntimeException $exception) {
        }

        $this->assertTrue($visibility->isReadable($secret));
    }

    public function testPartyUnlocksAreAddedUp(): void
    {
        [$visibility, $player] = $this->partyVisibility([10 => [1], 11 => [2]]);
        $first = $this->location(1, Access::LOCKED);
        $second = $this->location(2, Access::LOCKED);
        $third = $this->location(3, Access::LOCKED);

        $player->asParty([$this->character(10), $this->character(11)], function () use ($visibility, $first, $second, $third) {
            $this->assertTrue($visibility->isExplored($first));
            $this->assertTrue($visibility->isExplored($second));
            $this->assertFalse($visibility->isExplored($third));
        });
    }

    public function testTheSameVisibilityGivesOneStatePerPerspective(): void
    {
        [$visibility, $player] = $this->partyVisibility([10 => [1]]);
        $locked = $this->location(1, Access::LOCKED);
        $party = [$this->character(10)];

        $this->assertSame(Visibility::LOCKED, $visibility->state($locked));
        $this->assertSame(Visibility::UNLOCKED, $player->asParty($party, fn () => $visibility->state($locked)));
        $this->assertSame(Visibility::LOCKED, $visibility->state($locked));
        $this->assertSame(Visibility::UNLOCKED, $player->asParty($party, fn () => $visibility->state($locked)));
    }

    public function testGmOnlyMarkerIsHiddenFromTheGameMasterInPartyMode(): void
    {
        [$visibility, $player] = $this->partyVisibility([]);
        $secret = (new PlanMarker())->setGmOnly(true);

        $this->assertTrue($visibility->isMarkerShown($secret));
        $this->assertFalse($player->asParty([$this->character(10)], fn () => $visibility->isMarkerShown($secret)));
    }

    private function partyVisibility(array $unlockedByCharacter): array
    {
        $security = $this->createMock(Security::class);
        $security->method('isGranted')->willReturn(true);
        $player = new CurrentPlayer($security);

        $repository = $this->createMock(UnlockRepository::class);
        $repository->method('findUnlockedIds')->willReturn([]);
        $repository->method('mapForCharacters')->willReturnCallback(function (array $characters) use ($unlockedByCharacter) {
            $map = [];
            foreach ($characters as $character) {
                foreach ($unlockedByCharacter[$character->getId()] ?? [] as $locationId) {
                    $map['location'][$locationId] = new \DateTime();
                }
            }

            return $map;
        });

        $chapter = $this->createMock(CurrentChapter::class);
        $chapter->method('isRevealed')->willReturn(false);

        return [new Visibility($player, $repository, $chapter), $player];
    }

    private function visibility(bool $gameMaster, array $unlocks = [], bool $revealed = false): Visibility
    {
        $player = $this->createMock(CurrentPlayer::class);
        $player->method('seesAll')->willReturn($gameMaster);

        $repository = $this->createMock(UnlockRepository::class);
        $repository->method('mapForCharacters')->willReturn($unlocks);
        $repository->method('findUnlockedIds')->willReturn([]);

        $chapter = $this->createMock(CurrentChapter::class);
        $chapter->method('isRevealed')->willReturn($revealed);

        return new Visibility($player, $repository, $chapter);
    }
}
