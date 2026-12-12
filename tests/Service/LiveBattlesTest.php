<?php

namespace App\Tests\Service;

use App\Entity\Battle;
use App\Repository\BattleRepository;
use App\Repository\PlayStateRepository;
use App\Security\GameMasterVoter;
use App\Service\CurrentPlayer;
use App\Service\LiveBattles;
use App\Tests\EntityFactoryTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Security;

class LiveBattlesTest extends TestCase
{
    use EntityFactoryTrait;

    private $battleRepository;
    private $security;
    private $shownBattleId;

    protected function setUp(): void
    {
        $this->battleRepository = $this->createMock(BattleRepository::class);
        $this->security = $this->createMock(Security::class);
        $this->shownBattleId = null;
    }

    public function testThePlayerBattleComesBeforeTheOtherLiveBattles(): void
    {
        $mine = $this->battle(5);
        $this->battleRepository->method('findLiveFor')->with([7])->willReturn([$mine]);
        $this->battleRepository->expects($this->never())->method('findLive');

        $featured = $this->liveBattles()->featured();

        $this->assertSame($mine, $featured['battle']);
        $this->assertTrue($featured['participant']);
        $this->assertSame('Rejoindre', $featured['label']);
        $this->assertSame('/battle/5', $featured['url']);
    }

    public function testAPlayerWatchesALiveBattleWithoutTheirCharacter(): void
    {
        $live = $this->battle(6);
        $this->battleRepository->method('findLiveFor')->willReturn([]);
        $this->battleRepository->method('findLive')->willReturn([$live, $this->battle(8)]);
        $this->security->method('isGranted')->willReturn(false);

        $featured = $this->liveBattles()->featured();

        $this->assertSame($live, $featured['battle']);
        $this->assertFalse($featured['participant']);
        $this->assertSame('Regarder', $featured['label']);
        $this->assertSame('/battle/6', $featured['url']);
    }

    public function testTheGameMasterJoinsALiveBattle(): void
    {
        $this->battleRepository->method('findLiveFor')->willReturn([]);
        $this->battleRepository->method('findLive')->willReturn([$this->battle(6)]);
        $this->security->method('isGranted')->with(GameMasterVoter::GAME_MASTER)->willReturn(true);

        $featured = $this->liveBattles()->featured();

        $this->assertTrue($featured['participant']);
        $this->assertSame('Rejoindre', $featured['label']);
    }

    public function testNothingIsFeaturedWithoutALiveBattle(): void
    {
        $this->battleRepository->method('findLiveFor')->willReturn([]);
        $this->battleRepository->method('findLive')->willReturn([]);

        $this->assertNull($this->liveBattles()->featured());
    }

    public function testABattleShownByTheScenePlayerLeadsToThePlayersScreen(): void
    {
        $this->shownBattleId = 5;
        $this->battleRepository->method('findLiveFor')->willReturn([$this->battle(5)]);

        $this->assertSame('/play', $this->liveBattles()->featured()['url']);
    }

    public function testAnotherBattleShownByTheScenePlayerKeepsTheBattlePage(): void
    {
        $this->shownBattleId = 9;
        $this->battleRepository->method('findLiveFor')->willReturn([$this->battle(5)]);

        $this->assertSame('/battle/5', $this->liveBattles()->featured()['url']);
    }

    public function testTheFeaturedBattleIsSearchedOncePerRequest(): void
    {
        $this->battleRepository->expects($this->once())->method('findLiveFor')->willReturn([]);
        $this->battleRepository->expects($this->once())->method('findLive')->willReturn([]);
        $liveBattles = $this->liveBattles();

        $liveBattles->featured();
        $liveBattles->featured();
    }

    private function liveBattles(): LiveBattles
    {
        $currentPlayer = $this->createMock(CurrentPlayer::class);
        $currentPlayer->method('characterIds')->willReturn([7]);

        $playStateRepository = $this->createMock(PlayStateRepository::class);
        $playStateRepository->method('shownBattleId')->willReturnCallback(fn () => $this->shownBattleId);

        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(fn (string $route, array $parameters = []) => $route === 'play' ? '/play' : '/' . $route . '/' . $parameters['id']);

        return new LiveBattles($this->battleRepository, $currentPlayer, $this->security, $playStateRepository, $urlGenerator);
    }

    private function battle(int $id): Battle
    {
        return $this->entity(Battle::class, ['id' => $id], (new Battle())->setStatus(Battle::STATUS_STARTED));
    }
}
