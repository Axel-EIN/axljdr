<?php

namespace App\Tests\Service;

use App\Entity\Access;
use App\Entity\Ambience;
use App\Entity\Battle;
use App\Entity\Lieu;
use App\Entity\Personnage;
use App\Entity\PlanMarker;
use App\Entity\PlayState;
use App\Entity\Stage;
use App\Repository\PersonnageRepository;
use App\Repository\PlayStateRepository;
use App\Repository\UnlockRepository;
use App\Service\BattlePresenter;
use App\Service\CurrentChapter;
use App\Service\CurrentPlayer;
use App\Service\Exploration;
use App\Service\ScenePlayer;
use App\Service\Unlocker;
use App\Service\Visibility;
use App\Tests\EntityFactoryTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Security;

class ScenePlayerTest extends TestCase
{
    use EntityFactoryTrait;

    private $state;
    private $unlocker;
    private $unlocks;
    private $party;
    private $npcs;
    private $battlePresenter;

    protected function setUp(): void
    {
        $this->battlePresenter = $this->createMock(BattlePresenter::class);
        $this->state = new PlayState();
        $this->unlocker = $this->createMock(Unlocker::class);
        $this->unlocks = [];
        $this->party = [$this->character(10), $this->character(11)];
        $this->npcs = [];
    }

    public function testShowPutsTheStageOnScreen(): void
    {
        $location = $this->location(1, Access::PUBLIC);
        $stage = (new Stage())->setLocation($location)->setTimeOfDay(Ambience::NIGHT)->setWeather(Ambience::RAIN);

        $this->assertTrue($this->player()->show($stage));

        $this->assertSame(PlayState::STAGE, $this->state->getMode());
        $this->assertSame($stage, $this->state->getStage());
        $this->assertSame($location, $this->state->getLocation());
        $this->assertSame(Ambience::NIGHT, $this->state->getTimeOfDay());
        $this->assertSame(Ambience::RAIN, $this->state->getWeather());
        $this->assertSame(1, $this->state->getVersion());
        $this->assertTrue($this->state->isLive());
    }

    public function testVersionOnlyGrowsWhenTheStateChanges(): void
    {
        $player = $this->player();
        $stage = new Stage();

        $player->show($stage);
        $this->assertFalse($player->show($stage));
        $this->assertSame(1, $this->state->getVersion());

        $player->show(new Stage());
        $this->assertSame(2, $this->state->getVersion());
    }

    public function testRefreshAlwaysGrowsTheVersion(): void
    {
        $player = $this->player();

        $player->refresh();
        $player->refresh();

        $this->assertSame(2, $this->state->getVersion());
    }

    public function testExploreKeepsTheStageAndBackReturnsToIt(): void
    {
        $player = $this->player();
        $stageLocation = $this->location(1, Access::PUBLIC);
        $stage = (new Stage())->setLocation($stageLocation);
        $explored = $this->location(2, Access::PUBLIC);

        $player->show($stage);
        $player->explore($explored, PlanMarker::INTERIOR);

        $this->assertSame(PlayState::EXPLORATION, $this->state->getMode());
        $this->assertSame($explored, $this->state->getLocation());
        $this->assertSame(PlanMarker::INTERIOR, $this->state->getLevel());
        $this->assertSame($stage, $this->state->getStage());

        $player->back();

        $this->assertSame(PlayState::STAGE, $this->state->getMode());
        $this->assertSame($stageLocation, $this->state->getLocation());
        $this->assertNull($this->state->getLevel());
    }

    public function testBackWithoutStageGoesIdle(): void
    {
        $player = $this->player();
        $player->explore($this->location(1, Access::PUBLIC), null);

        $player->back();

        $this->assertSame(PlayState::IDLE, $this->state->getMode());
        $this->assertNull($this->state->getLocation());
        $this->assertFalse($this->state->isLive());
    }

    public function testExploreRefusesAnUnknownLevel(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->player()->explore($this->location(1, Access::PUBLIC), 'cellar');
    }

    public function testIdleClearsTheScreen(): void
    {
        $player = $this->player();
        $player->show((new Stage())->setLocation($this->location(1, Access::PUBLIC))->setWeather(Ambience::SNOW));

        $player->idle();

        $this->assertSame(PlayState::IDLE, $this->state->getMode());
        $this->assertNull($this->state->getStage());
        $this->assertNull($this->state->getLocation());
        $this->assertNull($this->state->getWeather());
    }

    public function testSetAmbienceChangesTimeAndWeather(): void
    {
        $player = $this->player();

        $this->assertTrue($player->setAmbience(Ambience::DUSK, Ambience::PETALS));
        $this->assertFalse($player->setAmbience(Ambience::DUSK, Ambience::PETALS));

        $this->assertSame(Ambience::DUSK, $this->state->getTimeOfDay());
        $this->assertSame(Ambience::PETALS, $this->state->getWeather());
        $this->assertSame(1, $this->state->getVersion());
    }

    public function testSetAmbienceRefusesAnUnknownWeather(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->player()->setAmbience(null, 'thunder');
    }

    public function testChangeAmbienceKeepsTheOtherSetting(): void
    {
        $player = $this->player();
        $player->setAmbience(Ambience::DUSK, Ambience::RAIN);

        $this->assertTrue($player->changeAmbience('time_of_day', Ambience::NIGHT));
        $this->assertSame(Ambience::RAIN, $this->state->getWeather());

        $this->assertTrue($player->changeAmbience('weather', null));
        $this->assertSame(Ambience::NIGHT, $this->state->getTimeOfDay());
        $this->assertNull($this->state->getWeather());
    }

    public function testChangeAmbienceRefusesAnUnknownSetting(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->player()->changeAmbience('season', null);
    }

    public function testSpotKeepsAVisibleLevel(): void
    {
        $location = $this->location(1, Access::PUBLIC)->setSurroundingsMap('around.jpg')->setPlanMap('plan.jpg');
        $player = $this->player();
        $player->explore($location, PlanMarker::INTERIOR);

        $this->assertSame(['location' => $location, 'level' => PlanMarker::INTERIOR, 'marker' => null], $player->spot());
    }

    public function testSpotFallsBackOnTheFirstLevel(): void
    {
        $location = $this->location(1, Access::PUBLIC)->setSurroundingsMap('around.jpg')->setLocX('10')->setLocY('20');
        $player = $this->player();
        $player->explore($location, PlanMarker::EXTERIOR);

        $this->assertSame(['location' => $location, 'level' => PlayState::MAP, 'marker' => null], $player->spot());
    }

    public function testSpotFallsBackOnTheClosestReadableExplorableAncestor(): void
    {
        $region = $this->location(1, Access::PUBLIC)->setPlanMap('region.jpg');
        $town = $this->location(2, Access::PUBLIC)->setParent($region);
        $secret = $this->location(3, Access::SECRET)->setPlanMap('secret.jpg')->setParent($town);
        $player = $this->player();
        $player->explore($secret, PlanMarker::INTERIOR);

        $this->assertSame(['location' => $region, 'level' => PlanMarker::INTERIOR, 'marker' => null], $player->spot());
    }

    public function testSpotIsEmptyWhenThePartySeesNothingToExplore(): void
    {
        $player = $this->player();
        $player->explore($this->location(1, Access::SECRET)->setPlanMap('secret.jpg'), null);

        $this->assertNull($player->spot());
    }

    public function testSpotIsEmptyOutsideExploration(): void
    {
        $player = $this->player();
        $player->show((new Stage())->setLocation($this->location(1, Access::PUBLIC)->setPlanMap('plan.jpg')));

        $this->assertNull($player->spot());
    }

    public function testSpotUsesThePartyUnlocks(): void
    {
        $this->unlocks = ['location' => [1 => new \DateTime()]];
        $location = $this->location(1, Access::LOCKED)->setPlanMap('plan.jpg');
        $player = $this->player();
        $player->explore($location, PlanMarker::INTERIOR);

        $this->assertSame(['location' => $location, 'level' => PlanMarker::INTERIOR, 'marker' => null], $player->spot());
    }

    public function testExploreShowsTheImageOfAMarkerOnItsPlan(): void
    {
        $location = $this->location(1, Access::PUBLIC)->setSurroundingsMap('around.jpg')->setPlanMap('plan.jpg');
        $marker = $this->marker($location, PlanMarker::SURROUNDINGS);
        $player = $this->player();

        $this->assertTrue($player->explore($location, PlayState::MARKER, $marker));

        $this->assertSame(PlayState::EXPLORATION, $this->state->getMode());
        $this->assertSame(PlanMarker::SURROUNDINGS, $this->state->getLevel());
        $this->assertSame($marker, $this->state->getMarker());
        $this->assertSame(1, $this->state->getVersion());
        $this->assertSame(['location' => $location, 'level' => PlanMarker::SURROUNDINGS, 'marker' => $marker], $player->spot());
    }

    public function testExploreRefusesAMarkerOfAnotherLocation(): void
    {
        $other = $this->location(2, Access::PUBLIC)->setPlanMap('other.jpg');
        $marker = $this->marker($other, PlanMarker::INTERIOR);

        $this->expectException(\InvalidArgumentException::class);

        $this->player()->explore($this->location(1, Access::PUBLIC)->setPlanMap('plan.jpg'), PlayState::MARKER, $marker);
    }

    public function testExploreRefusesAMarkerOnlyTheGameMasterSees(): void
    {
        $location = $this->location(1, Access::PUBLIC)->setPlanMap('plan.jpg');
        $marker = $this->marker($location, PlanMarker::INTERIOR)->setGmOnly(true);

        $this->expectException(\InvalidArgumentException::class);

        $this->player()->explore($location, PlayState::MARKER, $marker);
    }

    public function testExploreRefusesAMarkerWithoutImage(): void
    {
        $location = $this->location(1, Access::PUBLIC)->setPlanMap('plan.jpg');
        $marker = $this->marker($location, PlanMarker::INTERIOR)->setImage(null);

        $this->expectException(\InvalidArgumentException::class);

        $this->player()->explore($location, PlayState::MARKER, $marker);
    }

    public function testShowableMarkersKeepOnlyTheMarkersThePlayersCanSee(): void
    {
        $location = $this->location(1, Access::PUBLIC)->setPlanMap('plan.jpg');
        $door = $this->marker($location, PlanMarker::INTERIOR);
        $this->marker($location, PlanMarker::INTERIOR)->setGmOnly(true);
        $this->marker($location, PlanMarker::INTERIOR)->setImage(null);
        $this->marker($location, PlanMarker::SURROUNDINGS);

        $this->assertSame([$door], $this->player()->showableMarkers($location));
    }

    public function testShowableMarkersAreEmptyWhenThePartyCannotReadTheLocation(): void
    {
        $location = $this->location(1, Access::SECRET)->setPlanMap('plan.jpg');
        $this->marker($location, PlanMarker::INTERIOR);

        $this->assertSame([], $this->player()->showableMarkers($location));
    }

    public function testExploreRefusesTheMarkerLevelWithoutMarker(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->player()->explore($this->location(1, Access::PUBLIC)->setPlanMap('plan.jpg'), PlayState::MARKER);
    }

    public function testExploreBackAndIdleCloseTheImageOfTheMarker(): void
    {
        $location = $this->location(1, Access::PUBLIC)->setPlanMap('plan.jpg');
        $marker = $this->marker($location, PlanMarker::INTERIOR);
        $player = $this->player();

        $player->explore($location, PlayState::MARKER, $marker);
        $this->assertTrue($player->explore($location, PlanMarker::INTERIOR));
        $this->assertNull($this->state->getMarker());

        $player->explore($location, PlayState::MARKER, $marker);
        $player->back();
        $this->assertNull($this->state->getMarker());

        $player->explore($location, PlayState::MARKER, $marker);
        $player->idle();
        $this->assertNull($this->state->getMarker());
        $this->assertSame(6, $this->state->getVersion());
    }

    public function testSpotDropsAMarkerHiddenAfterward(): void
    {
        $location = $this->location(1, Access::PUBLIC)->setPlanMap('plan.jpg');
        $marker = $this->marker($location, PlanMarker::INTERIOR);
        $player = $this->player();
        $player->explore($location, PlayState::MARKER, $marker);

        $marker->setGmOnly(true);

        $this->assertSame(['location' => $location, 'level' => PlanMarker::INTERIOR, 'marker' => null], $player->spot());
    }

    public function testCastMarksTheCharactersThePartyDoesNotKnow(): void
    {
        $known = $this->character(20)->setAccess(Access::PUBLIC);
        $unknown = $this->character(21)->setAccess(Access::SECRET);
        $player = $this->player();
        $player->show((new Stage())->addCharacter($known)->addCharacter($unknown));

        $this->assertSame([
            ['character' => $known, 'known' => true, 'side' => PlayState::RIGHT],
            ['character' => $unknown, 'known' => false, 'side' => PlayState::RIGHT],
        ], $player->cast());
    }

    public function testShowCopiesTheStageCastIntoTheLiveCast(): void
    {
        $first = $this->character(20);
        $second = $this->character(21);
        $stage = (new Stage())->addCharacter($first);
        $player = $this->player();
        $player->addCharacter($second);

        $player->show($stage);

        $this->assertSame([$first], $this->state->getCharacters()->toArray());
    }

    public function testAddAndRemoveChangeOnlyTheLiveCast(): void
    {
        $guest = $this->character(20);
        $stage = new Stage();
        $player = $this->player();
        $player->show($stage);

        $this->assertTrue($player->addCharacter($guest));
        $this->assertFalse($player->addCharacter($guest));
        $this->assertSame([$guest], $this->state->getCharacters()->toArray());
        $this->assertCount(0, $stage->getCharacters());
        $this->assertSame(2, $this->state->getVersion());

        $this->assertTrue($player->removeCharacter($guest));
        $this->assertFalse($player->removeCharacter($guest));
        $this->assertCount(0, $this->state->getCharacters());
        $this->assertSame(3, $this->state->getVersion());
    }

    public function testAddAcceptsAPlayerCharacter(): void
    {
        $hero = $this->character(20)->setEstPj(true);
        $player = $this->player();

        $this->assertTrue($player->addCharacter($hero));
        $this->assertSame([$hero], $this->state->getCharacters()->toArray());
    }

    public function testCastKnowsThePlayerCharactersAndListsThemFirst(): void
    {
        $npc = $this->character(20)->setAccess(Access::PUBLIC);
        $hero = $this->character(21)->setEstPj(true)->setAccess(Access::SECRET);
        $player = $this->player();
        $player->show((new Stage())->addCharacter($npc)->addCharacter($hero));

        $this->assertSame([
            ['character' => $hero, 'known' => true, 'side' => PlayState::LEFT],
            ['character' => $npc, 'known' => true, 'side' => PlayState::RIGHT],
        ], $player->cast());
    }

    public function testAddPartyAddsOnlyTheMissingLivingPlayers(): void
    {
        $this->party = [$this->character(10)->setEstPj(true), $this->character(11)->setEstPj(true)];
        $player = $this->player();
        $player->addCharacter($this->party[0]);

        $this->assertTrue($player->addParty());
        $this->assertSame($this->party, $this->state->getCharacters()->toArray());
        $this->assertFalse($player->addParty());
        $this->assertSame(2, $this->state->getVersion());
    }

    public function testAddPartyDoesNothingWithoutLivingPlayers(): void
    {
        $this->party = [];

        $this->assertFalse($this->player()->addParty());
        $this->assertCount(0, $this->state->getCharacters());
    }

    public function testPauseShowsTheWaitingScreenAndResumeRestoresTheGame(): void
    {
        $known = $this->character(20)->setAccess(Access::PUBLIC);
        $stage = (new Stage())->addCharacter($known)->setTimeOfDay(Ambience::NIGHT)->setWeather(Ambience::RAIN);
        $player = $this->player();
        $player->show($stage);

        $this->assertTrue($player->pause());
        $this->assertFalse($player->pause());
        $paused = $player->frame();

        $this->assertTrue($this->state->isLive());
        $this->assertTrue($paused['paused']);
        $this->assertSame(PlayState::IDLE, $paused['mode']);
        $this->assertNull($paused['stage']);
        $this->assertSame([], $paused['cast']);
        $this->assertNull($paused['time_of_day']);
        $this->assertNull($paused['weather']);
        $this->assertSame(2, $paused['version']);

        $this->assertTrue($player->resume());
        $resumed = $player->frame();

        $this->assertFalse($resumed['paused']);
        $this->assertSame(PlayState::STAGE, $resumed['mode']);
        $this->assertSame($stage, $resumed['stage']);
        $this->assertSame([$known], array_column($resumed['cast'], 'character'));
        $this->assertSame(Ambience::NIGHT, $resumed['time_of_day']);
        $this->assertSame(Ambience::RAIN, $resumed['weather']);
    }

    public function testForgetIdlesTheScreenWhenTheStageIsShown(): void
    {
        $stage = new Stage();
        $player = $this->player();
        $player->show($stage);
        $player->showBattle($this->battle(Battle::STATUS_STARTED));

        $this->assertTrue($player->forget($stage));

        $this->assertNull($this->state->getStage());
        $this->assertNull($this->state->getBattle());
        $this->assertFalse($this->state->isLive());
    }

    public function testForgetKeepsTheExplorationWhenTheStageWaitsBehindIt(): void
    {
        $stage = new Stage();
        $location = $this->location(1, Access::PUBLIC);
        $player = $this->player();
        $player->show($stage);
        $player->explore($location, null);

        $this->assertTrue($player->forget($stage));

        $this->assertSame(PlayState::EXPLORATION, $this->state->getMode());
        $this->assertSame($location, $this->state->getLocation());
        $this->assertNull($this->state->getStage());
    }

    public function testStageOnScreenIsTheStageShownWithoutExploration(): void
    {
        $stage = new Stage();
        $player = $this->player();

        $this->assertNull($player->stageOnScreen());

        $player->show($stage);
        $this->assertSame($stage, $player->stageOnScreen());

        $player->showBattle($this->battle(Battle::STATUS_STARTED));
        $this->assertSame($stage, $player->stageOnScreen());

        $player->explore($this->location(1, Access::PUBLIC), null);
        $this->assertNull($player->stageOnScreen());
    }

    public function testCandidatesLeaveOutTheGroupAndTheCast(): void
    {
        [$first, $second] = $this->party;
        $this->npcs = [$this->character(30), $this->character(31)];
        $player = $this->player();
        $player->setImportGroup(false);
        $player->addToGroup($first);
        $player->addToGroup($this->npcs[0]);
        $player->show((new Stage())->addCharacter($second)->addCharacter($this->npcs[1]));

        $this->assertSame([$second], $player->playersOutsideGroup());
        $this->assertSame([$this->npcs[1]], $player->npcsOutsideGroup());
        $this->assertSame([$first], $player->playersOutsideCast());
        $this->assertSame([$this->npcs[0]], $player->npcsOutsideCast());
        $this->assertSame([$first, $this->npcs[0]], $player->groupOutsideCast());

        $player->importGroup();

        $this->assertSame([], $player->groupOutsideCast());
        $this->assertSame([], $player->playersOutsideCast());
        $this->assertSame([], $player->npcsOutsideCast());
    }

    public function testForgetIgnoresAnotherStage(): void
    {
        $player = $this->player();
        $player->show(new Stage());

        $this->assertFalse($player->forget(new Stage()));
        $this->assertSame(1, $this->state->getVersion());
    }

    public function testPauseKeepsTheExploration(): void
    {
        $location = $this->location(1, Access::PUBLIC)->setPlanMap('plan.jpg');
        $player = $this->player();
        $player->explore($location, PlanMarker::INTERIOR);
        $player->pause();

        $this->assertNull($player->frame()['spot']);

        $player->resume();

        $this->assertSame(['location' => $location, 'level' => PlanMarker::INTERIOR, 'marker' => null], $player->frame()['spot']);
    }

    public function testPauseDoesNothingWithoutAGame(): void
    {
        $this->assertFalse($this->player()->pause());
        $this->assertFalse($this->state->isPaused());
        $this->assertSame(0, $this->state->getVersion());
    }

    public function testIdleEndsThePauseAndEmptiesTheCast(): void
    {
        $player = $this->player();
        $player->show((new Stage())->addCharacter($this->character(20)));
        $player->pause();

        $player->idle();

        $this->assertFalse($this->state->isPaused());
        $this->assertCount(0, $this->state->getCharacters());
        $this->assertFalse($this->state->isLive());
    }

    public function testFrameShowsOnlyTheKnownCharacters(): void
    {
        $known = $this->character(20)->setAccess(Access::PUBLIC);
        $unknown = $this->character(21)->setAccess(Access::SECRET);
        $stage = (new Stage())->addCharacter($known)->addCharacter($unknown)->setWeather(Ambience::MIST);
        $player = $this->player();
        $player->show($stage);

        $frame = $player->frame();

        $this->assertSame(PlayState::STAGE, $frame['mode']);
        $this->assertSame($stage, $frame['stage']);
        $this->assertSame([$known], array_column($frame['cast'], 'character'));
        $this->assertSame(1, $frame['version']);
    }

    public function testFrameShowsTheStageLocationOnlyWhenThePartySeesIt(): void
    {
        $player = $this->player();

        $visible = $this->location(1, Access::PUBLIC);
        $player->show((new Stage())->setLocation($visible));
        $this->assertSame($visible, $player->frame()['location']);

        $player->show((new Stage())->setLocation($this->location(2, Access::SECRET)));
        $this->assertNull($player->frame()['location']);
    }

    public function testChangeLocationChangesOnlyTheLiveLocation(): void
    {
        $prepared = $this->location(1, Access::PUBLIC);
        $other = $this->location(2, Access::PUBLIC);
        $stage = (new Stage())->setLocation($prepared);
        $player = $this->player();
        $player->show($stage);

        $this->assertTrue($player->changeLocation($other));
        $this->assertSame($other, $this->state->getLocation());
        $this->assertSame($prepared, $stage->getLocation());

        $this->assertTrue($player->changeLocation(null));
        $this->assertNull($this->state->getLocation());
        $this->assertFalse($player->changeLocation(null));
    }

    public function testChangeLocationRefusesOutsideAStage(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->player()->changeLocation($this->location(1, Access::PUBLIC));
    }

    public function testChangeLocationDuringABattleOfTheStageMovesTheGame(): void
    {
        $prepared = $this->location(1, Access::PUBLIC);
        $other = $this->location(2, Access::PUBLIC);
        $stage = (new Stage())->setLocation($prepared);
        $player = $this->player();
        $player->show($stage);
        $player->showBattle($this->battle(Battle::STATUS_STARTED)->setStage($stage));

        $this->assertTrue($player->changeLocation($other));
        $this->assertSame($other, $this->state->getLocation());
        $this->assertSame($prepared, $stage->getLocation());
        $this->assertSame(PlayState::BATTLE, $this->state->getMode());
        $this->assertSame($other, $player->frame()['location']);

        $player->leaveBattle();

        $this->assertSame($other, $player->frame()['location']);
    }

    public function testChangeLocationRefusesDuringABattleOutsideTheStage(): void
    {
        $player = $this->player();
        $player->show(new Stage());
        $player->showBattle($this->battle(Battle::STATUS_STARTED));

        $this->expectException(\InvalidArgumentException::class);

        $player->changeLocation($this->location(1, Access::PUBLIC));
    }

    public function testChangeLocationRefusesDuringABattleOfAStageWithoutGame(): void
    {
        $player = $this->player();
        $player->showBattle($this->battle(Battle::STATUS_STARTED)->setStage(new Stage()));

        $this->expectException(\InvalidArgumentException::class);

        $player->changeLocation($this->location(1, Access::PUBLIC));
    }

    public function testChangeLocationRefusesDuringTheExploration(): void
    {
        $player = $this->player();
        $player->show(new Stage());
        $player->explore($this->location(1, Access::PUBLIC), null);

        $this->expectException(\InvalidArgumentException::class);

        $player->changeLocation($this->location(2, Access::PUBLIC));
    }

    public function testShowAddsTheGroupToTheStageCast(): void
    {
        $prepared = $this->character(20)->setAccess(Access::PUBLIC);
        $companion = $this->character(21)->setAccess(Access::PUBLIC);
        $this->state->addToGroup($prepared)->addToGroup($companion);
        $stage = (new Stage())->addCharacter($prepared);

        $this->player()->show($stage);

        $this->assertSame([$prepared, $companion], $this->state->getCharacters()->toArray());
        $this->assertSame([$prepared], $stage->getCharacters()->toArray());
    }

    public function testShowWithoutImportKeepsOnlyTheStageCast(): void
    {
        $prepared = $this->character(20)->setAccess(Access::PUBLIC);
        $this->state->addToGroup($this->character(21))->setImportGroup(false);

        $this->player()->show((new Stage())->addCharacter($prepared));

        $this->assertSame([$prepared], $this->state->getCharacters()->toArray());
    }

    public function testImportGroupAddsTheGroupAndKeepsTheCast(): void
    {
        $present = $this->character(20)->setAccess(Access::PUBLIC);
        $companion = $this->character(21)->setAccess(Access::PUBLIC);
        $player = $this->player();
        $player->setImportGroup(false);
        $player->show((new Stage())->addCharacter($present));
        $player->swapSide($present);
        $player->addToGroup($present);
        $player->addToGroup($companion);

        $this->assertTrue($player->importGroup());
        $this->assertSame([$present, $companion], $this->state->getCharacters()->toArray());
        $this->assertSame(PlayState::LEFT, $this->state->sideOf($present));
        $this->assertFalse($player->importGroup());
    }

    public function testGroupListsThePlayerCharactersFirst(): void
    {
        $npc = $this->character(20);
        $hero = $this->character(21)->setEstPj(true);
        $player = $this->player();
        $player->addToGroup($npc);
        $player->addToGroup($hero);

        $this->assertSame([$hero, $npc], $player->group());
        $this->assertTrue($player->removeFromGroup($npc));
        $this->assertSame([$hero], $player->group());
    }

    public function testSwapSideMovesACharacterToTheOtherSide(): void
    {
        $npc = $this->character(20)->setAccess(Access::PUBLIC);
        $player = $this->player();
        $player->show((new Stage())->addCharacter($npc));

        $this->assertTrue($player->swapSide($npc));
        $this->assertSame(PlayState::LEFT, $player->cast()[0]['side']);
        $this->assertSame(2, $this->state->getVersion());

        $this->assertTrue($player->swapSide($npc));
        $this->assertSame(PlayState::RIGHT, $player->cast()[0]['side']);
    }

    public function testSidesAreReadyWithOneParticipantOnEachSide(): void
    {
        $hero = $this->character(20)->setEstPj(true);
        $villain = $this->character(21);
        $player = $this->player();

        $player->addCharacter($hero);
        $this->assertFalse($player->sidesReady());

        $player->addCharacter($villain);
        $this->assertTrue($player->sidesReady());

        $player->swapSide($villain);
        $this->assertFalse($player->sidesReady());
    }

    public function testSwapSideRefusesACharacterOutsideTheCast(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->player()->swapSide($this->character(20));
    }

    public function testShowAndRemoveForgetTheSwappedSides(): void
    {
        $npc = $this->character(20)->setAccess(Access::PUBLIC);
        $stage = (new Stage())->addCharacter($npc);
        $player = $this->player();
        $player->show($stage);
        $player->swapSide($npc);

        $player->removeCharacter($npc);
        $player->addCharacter($npc);
        $this->assertSame(PlayState::RIGHT, $player->cast()[0]['side']);

        $player->swapSide($npc);
        $player->show($stage);
        $this->assertSame([], $this->state->getSwapped());
    }

    public function testFrameShowsThePlayerCharacters(): void
    {
        $hero = $this->character(20)->setEstPj(true)->setAccess(Access::SECRET);
        $npc = $this->character(21)->setAccess(Access::PUBLIC);
        $player = $this->player();
        $player->show((new Stage())->addCharacter($npc)->addCharacter($hero));

        $this->assertSame([$hero, $npc], array_column($player->frame()['cast'], 'character'));
    }

    public function testFrameIsIdleWhenTheStageWasDeleted(): void
    {
        $this->state->setMode(PlayState::STAGE);

        $frame = $this->player()->frame();

        $this->assertSame(PlayState::IDLE, $frame['mode']);
        $this->assertNull($frame['stage']);
    }

    public function testFrameIsIdleWhenThePartySeesNothingToExplore(): void
    {
        $player = $this->player();
        $player->explore($this->location(1, Access::SECRET)->setPlanMap('plan.jpg'), null);

        $frame = $player->frame();

        $this->assertSame(PlayState::IDLE, $frame['mode']);
        $this->assertNull($frame['spot']);
    }

    public function testRevealMarkerShowsItForGood(): void
    {
        $marker = (new PlanMarker())->setGmOnly(true);
        $player = $this->player();

        $this->assertTrue($player->revealMarker($marker));
        $this->assertFalse($marker->isGmOnly());
        $this->assertSame(1, $this->state->getVersion());

        $this->assertFalse($player->revealMarker($marker));
        $this->assertSame(1, $this->state->getVersion());
    }

    public function testRevealLocationUnlocksItForEveryPartyMember(): void
    {
        $location = $this->location(1, Access::LOCKED);
        $calls = [];
        $this->unlocker->expects($this->exactly(2))
            ->method('unlock')
            ->willReturnCallback(function (Personnage $member, $element) use (&$calls) {
                $calls[] = [$member, $element];
            });

        $this->assertTrue($this->player()->revealLocation($location));
        $this->assertSame([[$this->party[0], $location], [$this->party[1], $location]], $calls);
        $this->assertSame(1, $this->state->getVersion());
    }

    public function testRevealLocationIsSeenByThePartyInTheSameRequest(): void
    {
        $location = $this->location(1, Access::LOCKED);
        $this->unlocker->method('unlock')->willReturnCallback(function () {
            $this->unlocks = ['location' => [1 => new \DateTime()]];
        });
        $player = $this->player();

        $this->assertFalse($player->partySees($location));
        $player->revealLocation($location);

        $this->assertTrue($player->partySees($location));
    }

    public function testQuickBattleTitleNamesOnlyALocationThePartySees(): void
    {
        $player = $this->player();
        $this->assertSame('Combat', $player->quickBattleTitle());

        $this->state->setLocation($this->location(1, Access::LOCKED)->setNom('Repaire secret'));
        $this->assertSame('Combat', $player->quickBattleTitle());

        $this->state->setLocation($this->location(2, Access::PUBLIC)->setNom('Pont de Kyuden'));
        $this->assertSame('Combat : Pont de Kyuden', $player->quickBattleTitle());
    }

    public function testRevealLocationKeepsTheVersionWhenThePartyAlreadySeesIt(): void
    {
        $this->unlocks = ['location' => [1 => new \DateTime()]];

        $this->assertFalse($this->player()->revealLocation($this->location(1, Access::LOCKED)));
        $this->assertSame(0, $this->state->getVersion());
    }

    public function testRevealLocationDoesNothingWithoutLivingPlayers(): void
    {
        $this->party = [];
        $this->unlocker->expects($this->never())->method('unlock');

        $this->assertFalse($this->player()->revealLocation($this->location(1, Access::LOCKED)));
        $this->assertSame(0, $this->state->getVersion());
    }

    public function testRevealLocationIsComputedForThePartyEvenForTheGameMaster(): void
    {
        $this->assertTrue($this->player()->revealLocation($this->location(1, Access::SECRET)));
    }

    public function testRevealCharacterUnlocksItForEveryPartyMember(): void
    {
        $character = $this->character(21)->setAccess(Access::SECRET);
        $calls = [];
        $this->unlocker->expects($this->exactly(2))
            ->method('unlock')
            ->willReturnCallback(function (Personnage $member, $element) use (&$calls) {
                $calls[] = [$member, $element];
            });

        $this->assertTrue($this->player()->revealCharacter($character));
        $this->assertSame([[$this->party[0], $character], [$this->party[1], $character]], $calls);
        $this->assertSame(1, $this->state->getVersion());
    }

    public function testRevealCharacterKeepsTheVersionWhenThePartyAlreadyKnowsIt(): void
    {
        $this->assertFalse($this->player()->revealCharacter($this->character(20)->setAccess(Access::PUBLIC)));
        $this->assertSame(0, $this->state->getVersion());
    }

    public function testRevealCharacterIgnoresAPlayerCharacter(): void
    {
        $this->unlocker->expects($this->never())->method('unlock');

        $this->assertFalse($this->player()->revealCharacter($this->character(21)->setAccess(Access::SECRET)->setEstPj(true)));
        $this->assertSame(0, $this->state->getVersion());
    }

    public function testShowBattleKeepsTheStageAndLeaveBattleReturnsToIt(): void
    {
        $stage = (new Stage())->setTimeOfDay(Ambience::NIGHT);
        $battle = $this->battle(Battle::STATUS_STARTED);
        $player = $this->player();
        $player->show($stage);

        $this->assertTrue($player->showBattle($battle));
        $this->assertFalse($player->showBattle($battle));

        $this->assertSame(PlayState::BATTLE, $this->state->getMode());
        $this->assertSame(PlayState::STAGE, $this->state->getSceneMode());
        $this->assertSame($stage, $this->state->getStage());
        $this->assertSame(2, $this->state->getVersion());

        $this->assertTrue($player->leaveBattle());

        $this->assertSame(PlayState::STAGE, $this->state->getMode());
        $this->assertNull($this->state->getBattle());
        $this->assertSame($stage, $player->frame()['stage']);
        $this->assertSame(Ambience::NIGHT, $player->frame()['time_of_day']);
    }

    public function testFrameKeepsTheAmbienceOnlyForABattleOfTheStage(): void
    {
        $place = $this->location(1, Access::PUBLIC);
        $stage = (new Stage())->setTimeOfDay(Ambience::NIGHT)->setWeather(Ambience::RAIN)->setLocation($place);
        $player = $this->player();
        $player->show($stage);

        $player->showBattle($this->battle(Battle::STATUS_STARTED));
        $this->assertNull($player->frame()['time_of_day']);
        $this->assertNull($player->frame()['weather']);

        $player->showBattle($this->battle(Battle::STATUS_STARTED)->setStage($stage));
        $this->assertSame(Ambience::NIGHT, $player->frame()['time_of_day']);
        $this->assertSame($place, $player->frame()['location']);
        $this->assertSame(Ambience::RAIN, $player->frame()['weather']);
    }

    public function testLeaveBattleReturnsToTheExploration(): void
    {
        $location = $this->location(1, Access::PUBLIC)->setPlanMap('plan.jpg');
        $player = $this->player();
        $player->explore($location, PlanMarker::INTERIOR);
        $player->showBattle($this->battle(Battle::STATUS_PAUSED));

        $this->assertNull($player->frame()['spot']);

        $player->leaveBattle();

        $this->assertSame(PlayState::EXPLORATION, $this->state->getMode());
        $this->assertSame(['location' => $location, 'level' => PlanMarker::INTERIOR, 'marker' => null], $player->frame()['spot']);
    }

    public function testABattleCanBeShownWithoutAGame(): void
    {
        $player = $this->player();

        $player->showBattle($this->battle(Battle::STATUS_FINISHED));

        $this->assertTrue($this->state->isLive());

        $player->leaveBattle();

        $this->assertFalse($this->state->isLive());
    }

    public function testShowBattleRefusesAWaitingBattle(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->player()->showBattle($this->battle(Battle::STATUS_WAITING));
    }

    public function testShowAndIdleLeaveTheBattle(): void
    {
        $player = $this->player();
        $player->showBattle($this->battle(Battle::STATUS_STARTED));
        $player->show(new Stage());

        $this->assertNull($this->state->getBattle());

        $player->showBattle($this->battle(Battle::STATUS_STARTED));
        $player->idle();

        $this->assertNull($this->state->getBattle());
        $this->assertFalse($this->state->isLive());
    }

    public function testFrameShowsTheBattleAsAVisitorWithoutAmbience(): void
    {
        $battle = $this->battle(Battle::STATUS_STARTED);
        $this->battlePresenter->expects($this->once())
            ->method('state')
            ->with($battle, null, false)
            ->willReturn(['battle' => ['id' => 7]]);
        $player = $this->player();
        $player->show((new Stage())->setTimeOfDay(Ambience::NIGHT)->setWeather(Ambience::RAIN));
        $player->showBattle($battle);

        $frame = $player->frame();

        $this->assertSame(PlayState::BATTLE, $frame['mode']);
        $this->assertSame(['battle' => ['id' => 7]], $frame['battle']);
        $this->assertNull($frame['stage']);
        $this->assertNull($frame['time_of_day']);
        $this->assertNull($frame['weather']);
    }

    public function testPauseHidesTheBattle(): void
    {
        $this->battlePresenter->expects($this->never())->method('state');
        $player = $this->player();
        $player->showBattle($this->battle(Battle::STATUS_STARTED));
        $player->pause();

        $frame = $player->frame();

        $this->assertSame(PlayState::IDLE, $frame['mode']);
        $this->assertNull($frame['battle']);
    }

    public function testFrameIsIdleWhenTheShownBattleWasReset(): void
    {
        $battle = $this->battle(Battle::STATUS_STARTED);
        $player = $this->player();
        $player->showBattle($battle);
        $battle->setStatus(Battle::STATUS_WAITING);

        $frame = $player->frame();

        $this->assertSame(PlayState::IDLE, $frame['mode']);
        $this->assertNull($frame['battle']);
    }

    private function player(): ScenePlayer
    {
        $security = $this->createMock(Security::class);
        $security->method('isGranted')->willReturn(true);
        $currentPlayer = new CurrentPlayer($security);

        $unlockRepository = $this->createMock(UnlockRepository::class);
        $unlockRepository->method('findUnlockedIds')->willReturn([]);
        $unlockRepository->method('mapForCharacters')->willReturnCallback(fn (array $characters) => $characters === [] ? [] : $this->unlocks);

        $chapter = $this->createMock(CurrentChapter::class);
        $chapter->method('isRevealed')->willReturn(false);

        $visibility = new Visibility($currentPlayer, $unlockRepository, $chapter);
        $exploration = new Exploration($visibility, $this->createMock(UrlGeneratorInterface::class));

        $stateRepository = $this->createMock(PlayStateRepository::class);
        $stateRepository->method('current')->willReturn($this->state);

        $characterRepository = $this->createMock(PersonnageRepository::class);
        $characterRepository->method('findLivingPlayers')->willReturn($this->party);
        $characterRepository->method('findNpcsByName')->willReturn($this->npcs);

        return new ScenePlayer(
            $stateRepository,
            $characterRepository,
            $currentPlayer,
            $visibility,
            $exploration,
            $this->unlocker,
            $this->createMock(EntityManagerInterface::class),
            $this->battlePresenter
        );
    }

    private function marker(Lieu $location, string $plan): PlanMarker
    {
        $marker = (new PlanMarker())->setLocation($location)->setPlan($plan)->setX('10')->setY('20')->setTitle('Porte')->setImage('door.jpg');
        $location->getMarkers()->add($marker);

        return $marker;
    }

    private function battle(string $status): Battle
    {
        return (new Battle())->setStatus($status);
    }
}
