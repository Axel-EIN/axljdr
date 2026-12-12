<?php

namespace App\Tests\Service;

use App\Entity\Battle;
use App\Entity\BattleEvent;
use App\Entity\Combatant;
use App\Entity\Episode;
use App\Entity\Lieu;
use App\Entity\Personnage;
use App\Entity\Scene;
use App\Entity\Stage;
use App\Entity\Utilisateur;
use App\Repository\BattleEventRepository;
use App\Repository\PersonnageRepository;
use App\Service\BattleEngine;
use App\Service\BattlePresenter;
use App\Service\CharacterStats;
use App\Service\DiceRoller;
use App\Service\NameTagger;
use App\Service\SheetReader;
use App\Service\Visibility;
use App\Service\XpRanker;
use App\Tests\EntityFactoryTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Asset\Packages;

class BattlePresenterTest extends TestCase
{
    use EntityFactoryTrait;

    private const QUICK_STATS = [
        'nd' => '20',
        'initiative' => '4g3',
        'attack' => '5g3',
        'damage' => '4g2',
        'terre' => '2',
    ];

    private const STATS = ['wounds', 'maxWounds', 'void', 'voidSpent', 'initiativeFormula', 'attacks', 'attackFormulas', 'damageFormula', 'dodgeFormula'];

    private const PUBLIC_STATS = ['name', 'portrait', 'player', 'side', 'stance', 'tn', 'out', 'woundLevel'];

    private BattlePresenter $presenter;
    private bool $readable = false;

    protected function setUp(): void
    {
        $stats = new CharacterStats(new XpRanker($this->createMock(PersonnageRepository::class)), new SheetReader());
        $packages = $this->createMock(Packages::class);
        $packages->method('getUrl')->willReturnArgument(0);
        $visibility = $this->createMock(Visibility::class);
        $visibility->method('isReadable')->willReturnCallback(fn () => $this->readable);
        $visibility->method('isListed')->willReturnCallback(fn () => $this->readable);

        $this->presenter = new BattlePresenter(
            new BattleEngine($this->createMock(EntityManagerInterface::class), $stats, new DiceRoller()),
            $stats,
            $this->createMock(BattleEventRepository::class),
            $packages,
            $this->createMock(NameTagger::class),
            $visibility
        );
    }

    public function testPlayerPlaysOnlyHisCharacter(): void
    {
        $owner = $this->user(1);
        $combatant = (new Combatant())->setPersonnage((new Personnage())->setJoueur($owner));

        $this->assertTrue($this->presenter->canPlay($combatant, $owner, false));
        $this->assertFalse($this->presenter->canPlay($combatant, $this->user(2), false));
        $this->assertFalse($this->presenter->canPlay($combatant, null, false));
    }

    public function testGameMasterPlaysEveryCharacter(): void
    {
        $combatant = (new Combatant())->setPersonnage(new Personnage());

        $this->assertTrue($this->presenter->canPlay($combatant, $this->user(3), true));
    }

    public function testEveryViewerSeesThePlayerCharacterStats(): void
    {
        $battle = $this->battle();

        foreach ([[$this->user(2), false], [null, false], [$this->user(1), false], [$this->user(3), true]] as [$viewer, $isGm]) {
            $player = $this->combatantOf($this->presenter->state($battle, $viewer, $isGm), 1);

            foreach ([...self::PUBLIC_STATS, ...self::STATS] as $key) {
                $this->assertArrayHasKey($key, $player);
            }
        }
    }

    public function testNonPlayerCharacterStatsStayPublic(): void
    {
        $npc = $this->combatantOf($this->presenter->state($this->battle(), null, false), 2);

        foreach (self::STATS as $key) {
            $this->assertArrayHasKey($key, $npc);
        }
    }

    public function testEventsKeepTheWoundsOfEveryCharacter(): void
    {
        $battle = $this->battle();
        $player = ['id' => 1, 'name' => 'Akodo', 'side' => Combatant::SIDE_A];
        $npc = ['id' => 2, 'name' => 'Bayushi', 'side' => Combatant::SIDE_B];
        $payloads = array_column($this->presenter->events([
            new BattleEvent($battle, BattleEvent::DAMAGE_DEALT, ['attacker' => $npc, 'target' => $player, 'dealt' => 5, 'wounds' => 12]),
            new BattleEvent($battle, BattleEvent::CORRECTED, ['combatant' => $player, 'field' => 'wounds', 'value' => 12]),
        ]), 'payload');

        $this->assertSame(12, $payloads[0]['wounds']);
        $this->assertSame(12, $payloads[1]['value']);
    }


    public function testWaitingBattleIsVisibleOnlyToTheGameMaster(): void
    {
        $battle = $this->battle();

        $this->assertFalse($this->presenter->isVisible($battle, false));
        $this->assertTrue($this->presenter->isVisible($battle, true));

        $battle->setStatus(Battle::STATUS_STARTED);
        $this->assertTrue($this->presenter->isVisible($battle, false));
    }

    public function testBackgroundFallsBackOnlyToReadableImages(): void
    {
        $lieu = (new Lieu())->setNom('Château')->setImage('lieu.jpg');
        $scene = (new Scene())->setImage('scene.jpg')->setLieu($lieu)->setEpisodeParent(new Episode());
        $battle = $this->battle()->setScene($scene);

        $state = $this->presenter->state($battle, null, false);
        $this->assertNull($state['battle']['background']);
        $this->assertNull($state['battle']['location']);

        $this->readable = true;
        $state = $this->presenter->state($battle, null, false);
        $this->assertSame('scene.jpg', $state['battle']['background']);
        $this->assertSame('Château', $state['battle']['location']);

        $battle->setBackground('battle.jpg');
        $this->assertSame('battle.jpg', $this->presenter->state($battle, null, false)['battle']['background']);
    }

    public function testBattleOfAStageTakesItsImageAndLocation(): void
    {
        $lieu = (new Lieu())->setNom('Pont')->setImage('pont.jpg');
        $stage = (new Stage())->setTitle('Embuscade')->setImage('embuscade.jpg')->setLocation($lieu);
        $battle = $this->battle()->setStage($stage);
        $this->readable = true;

        $state = $this->presenter->state($battle, null, false);

        $this->assertSame('embuscade.jpg', $state['battle']['background']);
        $this->assertSame('Pont', $state['battle']['location']);
        $this->assertTrue($state['battle']['inScene']);
        $this->assertFalse($this->presenter->state($this->battle(), null, false)['battle']['inScene']);
    }

    private function battle(): Battle
    {
        $battle = (new Battle())->setTitle('Duel');
        $this->combatant($battle, 1, Combatant::SIDE_A, 'Akodo', true)->getPersonnage()->setJoueur($this->user(1));
        $this->combatant($battle, 2, Combatant::SIDE_B, 'Bayushi', false);

        return $battle;
    }

    private function combatant(Battle $battle, int $id, string $side, string $name, bool $isPlayer): Combatant
    {
        $character = $this->newCharacter();
        $character->setPrenom($name)->setEstPj($isPlayer);
        $combatant = (new Combatant())->setSide($side)->setPersonnage($character)->setQuickStats(self::QUICK_STATS);
        $this->entity(Combatant::class, ['id' => $id], $combatant);
        $battle->addCombatant($combatant);

        return $combatant;
    }

    private function combatantOf(array $state, int $id): array
    {
        foreach ($state['combatants'] as $combatant) {
            if ($combatant['id'] === $id) {
                return $combatant;
            }
        }

        $this->fail('Participant introuvable.');
    }

    private function user(int $id): Utilisateur
    {
        return $this->entity(Utilisateur::class, ['id' => $id]);
    }
}
