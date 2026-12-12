<?php

namespace App\Tests\Service;

use App\Entity\Lieu;
use App\Entity\PlanMarker;
use App\Service\Exploration;
use App\Service\Visibility;
use App\Tests\EntityFactoryTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class ExplorationTest extends TestCase
{
    use EntityFactoryTrait;

    public function testOwnLevelsFollowTheMapOrder(): void
    {
        $location = $this->location(1)->setPlanMap('plan.jpg')->setSurroundingsMap('around.jpg');

        $levels = $this->exploration()->levels($location);

        $this->assertSame(['surroundings', 'interior'], array_column($levels, 'key'));
        $this->assertSame(['1-surroundings', '1-interior'], array_column($levels, 'source'));
        $this->assertSame([false, false], array_column($levels, 'inherited'));
    }

    public function testOwnLevelSpotComesFromThePlacedSelfMarker(): void
    {
        $location = $this->location(1)->setSurroundingsMap('around.jpg')->setPlanMap('plan.jpg');
        $this->marker($location, PlanMarker::SURROUNDINGS, $location, '15', '25');

        $levels = $this->exploration()->levels($location);

        $this->assertSame(['x' => '15', 'y' => '25'], $levels[0]['spot']);
        $this->assertNull($levels[1]['spot']);
    }

    public function testTextOnlySurroundingsAreInheritedFromTheParentMap(): void
    {
        $parent = $this->location(1)->setPlanMap('plan.jpg');
        $location = $this->location(2)->setParent($parent)->setSurroundingsDesc('Texte');
        $this->marker($parent, PlanMarker::INTERIOR, $location, '10', '20');

        $levels = $this->exploration()->levels($location);

        $this->assertSame('surroundings', $levels[0]['key']);
        $this->assertTrue($levels[0]['inherited']);
        $this->assertSame('plan.jpg', $levels[0]['image']);
    }

    public function testSurroundingsAreInheritedFromTheClosestParentMap(): void
    {
        $parent = $this->location(1)->setSurroundingsMap('around.jpg')->setPlanMap('plan.jpg');
        $location = $this->location(2)->setParent($parent)->setPlanMap('room.jpg');
        $this->marker($parent, PlanMarker::SURROUNDINGS, $location, '10', '20');
        $marker = $this->marker($parent, PlanMarker::INTERIOR, $location, '30', '40');

        $levels = $this->exploration()->levels($location);

        $this->assertSame($marker, $this->exploration()->inheritedSurroundings($location));
        $this->assertSame(['surroundings', 'interior'], array_column($levels, 'key'));
        $this->assertTrue($levels[0]['inherited']);
        $this->assertSame('plan.jpg', $levels[0]['image']);
        $this->assertSame('1-interior', $levels[0]['source']);
        $this->assertSame(['x' => '30', 'y' => '40'], $levels[0]['spot']);
        $this->assertSame([$marker], $levels[0]['markers']);
    }

    public function testNoInheritedSurroundingsWithoutAReadableParentMapAndMarker(): void
    {
        $hidden = $this->location(1)->setPlanMap('plan.jpg');
        $child = $this->location(2)->setParent($hidden);
        $this->marker($hidden, PlanMarker::INTERIOR, $child, '10', '20');
        $this->assertNull($this->exploration([1])->inheritedSurroundings($child));

        $blank = $this->location(3)->setPlanDesc('Texte');
        $child = $this->location(4)->setParent($blank);
        $this->marker($blank, PlanMarker::INTERIOR, $child, '10', '20');
        $this->assertNull($this->exploration()->inheritedSurroundings($child));

        $parent = $this->location(5)->setPlanMap('plan.jpg');
        $child = $this->location(6)->setParent($parent);
        $this->marker($parent, PlanMarker::INTERIOR, $child, null, null);
        $this->assertNull($this->exploration()->inheritedSurroundings($child));
        $this->assertFalse($this->exploration()->isExplorable($child));
    }

    public function testOwnSurroundingsMapWinsOverTheParentMap(): void
    {
        $parent = $this->location(1)->setPlanMap('plan.jpg');
        $location = $this->location(2)->setParent($parent)->setSurroundingsMap('own.jpg');
        $this->marker($parent, PlanMarker::INTERIOR, $location, '10', '20');

        $this->assertNull($this->exploration()->inheritedSurroundings($location));
        $this->assertSame('own.jpg', $this->exploration()->levels($location)[0]['image']);
    }

    public function testGmOnlyMarkersAreHiddenFromPlayers(): void
    {
        $location = $this->location(1)->setPlanMap('plan.jpg');
        $shown = $this->marker($location, PlanMarker::INTERIOR, $location, '10', '20');
        $secret = $this->marker($location, PlanMarker::INTERIOR, $location, '30', '40')->setGmOnly(true);

        $this->assertSame([$shown], $this->exploration()->levels($location)[0]['markers']);
        $this->assertSame([$shown, $secret], $this->exploration([], [], true)->levels($location)[0]['markers']);
    }

    public function testGmOnlyMarkersGiveNoSpotNorInheritedSurroundingsToPlayers(): void
    {
        $parent = $this->location(1)->setPlanMap('plan.jpg');
        $location = $this->location(2)->setParent($parent)->setSurroundingsMap('around.jpg');
        $this->marker($location, PlanMarker::SURROUNDINGS, $location, '15', '25')->setGmOnly(true);
        $child = $this->location(3)->setParent($parent);
        $this->marker($parent, PlanMarker::INTERIOR, $child, '10', '20')->setGmOnly(true);

        $this->assertNull($this->exploration()->levels($location)[0]['spot']);
        $this->assertNull($this->exploration()->inheritedSurroundings($child));
        $this->assertSame(['x' => '15', 'y' => '25'], $this->exploration([], [], true)->levels($location)[0]['spot']);
        $this->assertNotNull($this->exploration([], [], true)->inheritedSurroundings($child));
    }

    public function testFogCoversSurroundingsWithAPlayerMarker(): void
    {
        $location = $this->location(1)->setSurroundingsMap('around.jpg')->setPlanMap('plan.jpg');
        $target = $this->location(2);
        $this->marker($location, PlanMarker::SURROUNDINGS, $target, '10', '20');
        $this->marker($location, PlanMarker::INTERIOR, $target, '30', '40');

        $this->assertSame([true, false], array_column($this->exploration()->levels($location), 'fog'));
    }

    public function testNoFogWithOnlyGmOnlyMarkersEvenForTheGameMaster(): void
    {
        $location = $this->location(1)->setSurroundingsMap('around.jpg');
        $this->marker($location, PlanMarker::SURROUNDINGS, $this->location(2), '10', '20')->setGmOnly(true);

        $this->assertFalse($this->exploration()->levels($location)[0]['fog']);
        $this->assertFalse($this->exploration([], [], true)->levels($location)[0]['fog']);
    }

    public function testTrailListsTheListedAncestorsFromTheRoot(): void
    {
        $region = $this->location(1);
        $city = $this->location(2)->setParent($region);
        $palace = $this->location(3)->setParent($city);
        $room = $this->location(4)->setParent($palace);

        $trail = $this->exploration([], [2])->trail($room);

        $this->assertSame([1, 3], array_column($trail, 'id'));
        $this->assertSame('/world/location/1', $trail[0]['url']);
    }

    public function testTrailHasNoLinkToAnUnreadableAncestor(): void
    {
        $city = $this->location(1);
        $palace = $this->location(2)->setParent($city);

        $this->assertNull($this->exploration([1])->trail($palace)[0]['url']);
    }

    public function testTrailTellsWhichAncestorsAreExplorable(): void
    {
        $province = $this->location(1);
        $city = $this->location(2)->setParent($province)->setPlanMap('plan.jpg');
        $palace = $this->location(3)->setParent($city);

        $trail = $this->exploration()->trail($palace);

        $this->assertSame([false, true], array_column($trail, 'explorable'));
    }

    public function testTrailNeverOffersToExploreAnUnreadableAncestor(): void
    {
        $city = $this->location(1)->setPlanMap('plan.jpg');
        $palace = $this->location(2)->setParent($city);

        $this->assertFalse($this->exploration([1])->trail($palace)[0]['explorable']);
    }

    private function exploration(array $unreadable = [], array $unlisted = [], bool $gameMaster = false): Exploration
    {
        $visibility = $this->createMock(Visibility::class);
        $visibility->method('isMarkerShown')->willReturnCallback(fn (PlanMarker $marker) => $gameMaster || !$marker->isGmOnly());
        $visibility->method('isReadable')->willReturnCallback(fn (Lieu $location) => !in_array($location->getId(), $unreadable, true));
        $visibility->method('isListed')->willReturnCallback(fn (Lieu $location) => !in_array($location->getId(), $unlisted, true));
        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(fn (string $route, array $parameters) => '/world/location/' . $parameters['id']);

        return new Exploration($visibility, $urlGenerator);
    }

    private function marker(Lieu $location, string $plan, Lieu $target, ?string $x, ?string $y): PlanMarker
    {
        $marker = (new PlanMarker())->setLocation($location)->setPlan($plan)->setTarget($target)->setX($x)->setY($y);
        $location->getMarkers()->add($marker);

        return $marker;
    }
}
