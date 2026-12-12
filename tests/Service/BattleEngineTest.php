<?php

namespace App\Tests\Service;

use App\Entity\Battle;
use App\Entity\BattleEvent;
use App\Entity\Combatant;
use App\Entity\FichePersonnage;
use App\Entity\Personnage;
use App\Entity\Ring;
use App\Repository\PersonnageRepository;
use App\Service\BattleEngine;
use App\Service\CharacterStats;
use App\Service\DiceRoller;
use App\Service\SheetReader;
use App\Service\XpRanker;
use App\Tests\EntityFactoryTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class BattleEngineTest extends TestCase
{
    use EntityFactoryTrait;

    private const QUICK_STATS = [
        'nd' => '20',
        'initiative' => '4g3',
        'attack' => '5g3',
        'damage' => '4g2',
        'reduction' => '0',
        'terre' => '2',
        'air' => '2',
        'reflexes' => '3',
        'defense' => '2',
        'vide' => '2',
    ];

    private array $events = [];
    private array $faces = [];

    public function testStartOpensTheStancePhase(): void
    {
        [$engine, $battle, $a] = $this->duel();

        $engine->start($battle);

        $this->assertSame(0, $battle->getRound());
        $this->assertSame(Battle::PHASE_STANCES, $battle->getPhase());
        $this->assertTrue($engine->canChangeStance($battle, $a));
        $this->assertSame(['started'], $this->types());

        $this->expectException(\DomainException::class);
        $engine->setInitiative($battle, $a, 30);
    }

    public function testOpenInitiativeRollsOnlyTheAutomaticInitiatives(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $b->setAutoInitiative(true);
        $this->faces = [9, 9, 9, 9];
        $engine->start($battle);

        $engine->openInitiative($battle);

        $this->assertNull($a->getInitiative());
        $this->assertSame(27, $b->getInitiative());
        $this->assertSame(Battle::PHASE_INITIATIVE, $battle->getPhase());
        $this->assertFalse($engine->canChangeStance($battle, $a));

        $engine->setInitiative($battle, $a, 30);

        $this->assertSame(1, $battle->getRound());
        $this->assertNull($battle->getPhase());
        $this->assertSame($a, $engine->current($battle));
    }

    public function testManualStartWaitsForEveryInitiative(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();

        $engine->start($battle);
        $engine->openInitiative($battle);
        $engine->setInitiative($battle, $a, 30);

        $this->assertSame(0, $battle->getRound());
        $this->assertNull($engine->current($battle));

        $engine->setInitiative($battle, $b, 12);

        $this->assertSame(1, $battle->getRound());
        $this->assertSame($a, $engine->current($battle));
    }

    public function testManualInitiativeCannotBeOverwritten(): void
    {
        [$engine, $battle, $a] = $this->duel();
        $engine->start($battle);
        $engine->openInitiative($battle);
        $engine->setInitiative($battle, $a, 30);

        $this->expectException(\DomainException::class);
        $engine->setInitiative($battle, $a, 5);
    }

    public function testSwitchingACombatantToAutoDuringInitiativeRollsIt(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $engine->start($battle);
        $engine->openInitiative($battle);
        $engine->setInitiative($battle, $a, 30);
        $this->faces = [1, 1, 1, 1];

        $engine->setAutoInitiative($battle, $b, true);

        $this->assertSame(30, $a->getInitiative());
        $this->assertSame(3, $b->getInitiative());
        $this->assertSame(1, $battle->getRound());
        $this->assertSame($a, $engine->current($battle));
    }

    public function testAManualBattleSwitchedToAutoAtRoundZeroStillTakesTheMissingInitiatives(): void
    {
        [$engine, $battle, $a, $b] = $this->duel(Battle::MODE_MANUAL);
        $engine->start($battle);
        $engine->openInitiative($battle);
        $engine->setInitiative($battle, $a, 30);

        $engine->setMode($battle, Battle::MODE_AUTO);

        $this->assertSame(0, $battle->getRound());
        $this->assertSame(Battle::PHASE_INITIATIVE, $battle->getPhase());
        $this->assertNull($b->getInitiative());

        $this->faces = [1, 1, 1, 1];
        $engine->setAutoInitiative($battle, $b, true);

        $this->assertSame(3, $b->getInitiative());
        $this->assertSame(1, $battle->getRound());
        $this->assertSame($a, $engine->current($battle));
    }

    public function testAManualBattleSwitchedToAutoAtRoundZeroAcceptsAManualInitiative(): void
    {
        [$engine, $battle, $a, $b] = $this->duel(Battle::MODE_MANUAL);
        $engine->start($battle);
        $engine->openInitiative($battle);
        $engine->setMode($battle, Battle::MODE_AUTO);

        $engine->setInitiative($battle, $a, 30);
        $engine->setInitiative($battle, $b, 12);

        $this->assertSame(1, $battle->getRound());
        $this->assertSame($a, $engine->current($battle));
    }

    public function testResumeRollsTheInitiativesSwitchedToAutoDuringThePause(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $engine->start($battle);
        $engine->openInitiative($battle);
        $engine->pause($battle);
        $this->faces = [9, 9, 9, 1, 1, 1];

        $engine->setAutoInitiative($battle, $a, true);
        $engine->setAutoInitiative($battle, $b, true);

        $this->assertNull($a->getInitiative());
        $this->assertSame(0, $battle->getRound());

        $engine->resume($battle);

        $this->assertSame(27, $a->getInitiative());
        $this->assertSame(3, $b->getInitiative());
        $this->assertSame(1, $battle->getRound());
        $this->assertSame($a, $engine->current($battle));
    }

    public function testAssertStartableRefusesASideKnockedOutOnTheSheetWithoutChangingIt(): void
    {
        $battle = $this->battle(Battle::MODE_MANUAL);
        $this->combatant($battle, 1, Combatant::SIDE_A, 'Akodo');
        $shosuro = $this->combatant($battle, 2, Combatant::SIDE_B, 'Shosuro', $this->sheetCharacter(40));

        try {
            $this->engine()->assertStartable($battle);
            $this->fail('Le camp B devrait être refusé.');
        } catch (\DomainException $exception) {
            $this->assertSame("Le camp B n'a aucun personnage en état de combattre.", $exception->getMessage());
        }

        $this->assertFalse($shosuro->isOut());
        $this->assertSame(Battle::STATUS_WAITING, $battle->getStatus());
        $this->assertSame([], $this->events);
    }

    public function testStartGivesTheBaseQuickStatsToAnNpcWithoutThem(): void
    {
        [$engine, $battle, , $b] = $this->duel();
        $b->setQuickStats(null);

        $engine->start($battle);

        $this->assertSame(Battle::STATUS_STARTED, $battle->getStatus());
    }

    public function testStartRefusesAnInvalidQuickStat(): void
    {
        [$engine, $battle, , $b] = $this->duel();
        $b->setQuickStats(['attack' => 'cinq']);

        $this->expectException(\DomainException::class);
        $engine->start($battle);
    }

    public function testStartKnocksOutACharacterAlreadyOutOnHisSheet(): void
    {
        [$engine, $battle, $a] = $this->duel();
        $this->combatant($battle, 3, Combatant::SIDE_B, 'Shosuro', $this->sheetCharacter(35));

        $engine->start($battle);
        $engine->openInitiative($battle);
        $engine->setInitiative($battle, $a, 30);
        $engine->setInitiative($battle, $battle->getCombatant(2), 12);

        $this->assertTrue($battle->getCombatant(3)->isOut());
        $this->assertSame(1, $battle->getRound());
    }

    public function testStartRefusesASideWithoutStandingCharacter(): void
    {
        $battle = $this->battle(Battle::MODE_MANUAL);
        $this->combatant($battle, 1, Combatant::SIDE_A, 'Akodo');
        $this->combatant($battle, 2, Combatant::SIDE_B, 'Shosuro', $this->sheetCharacter(40));

        $this->expectException(\DomainException::class);
        $this->engine()->start($battle);
    }

    public function testHitDealsDamageKnocksOutAndWins(): void
    {
        [$engine, $battle, $a, $b] = $this->duel(Battle::MODE_MANUAL, [], ['reduction' => '3']);
        $this->begin($engine, $battle, $a, $b);

        $engine->playTurn($battle, $a, Combatant::STANCE_ATTACK, [2], ['attacks' => [['attack' => 25, 'damage' => 40]]]);

        $this->assertSame(37, $b->getWounds());
        $this->assertTrue($b->isOut());
        $this->assertSame(Battle::STATUS_FINISHED, $battle->getStatus());
        $this->assertSame(Combatant::SIDE_A, $battle->getWinnerSide());
        $this->assertContains('knocked-out', $this->types());
        $this->assertSame('victory', end($this->events)->getType());
    }

    public function testDamageIsWrittenOnTheSheet(): void
    {
        $battle = $this->battle(Battle::MODE_MANUAL);
        $a = $this->combatant($battle, 1, Combatant::SIDE_A, 'Akodo');
        $b = $this->combatant($battle, 2, Combatant::SIDE_B, 'Shosuro', $this->sheetCharacter(4));
        $engine = $this->engine();
        $this->begin($engine, $battle, $a, $b);

        $engine->playTurn($battle, $a, Combatant::STANCE_ATTACK, [2], ['attacks' => [['attack' => 50, 'damage' => 6]]]);

        $this->assertSame(10, $b->getPersonnage()->getFichePersonnage()->getWoundsTaken());
    }

    public function testMissPassesTheTurnThenStartsANewRound(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $this->begin($engine, $battle, $a, $b);

        $engine->playTurn($battle, $a, Combatant::STANCE_ATTACK, [2], ['attacks' => [['attack' => 5]]]);

        $this->assertSame(0, $b->getWounds());
        $this->assertSame($b, $engine->current($battle));

        $engine->playTurn($battle, $b, Combatant::STANCE_ATTACK, [1], ['attacks' => [['attack' => 5]]]);

        $this->assertSame(2, $battle->getRound());
        $this->assertSame($a, $engine->current($battle));
        $this->assertFalse($a->isPlayed());
    }

    public function testExpectTurnAcceptsTheCurrentTurn(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $this->begin($engine, $battle, $a, $b);

        $engine->expectTurn($battle, $a, 1);

        $this->assertSame($a, $engine->current($battle));
    }

    public function testExpectTurnRefusesATurnPlayedMeanwhile(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $this->begin($engine, $battle, $a, $b);
        $engine->playTurn($battle, $a, Combatant::STANCE_ATTACK, [2], ['attacks' => [['attack' => 5]]]);

        $this->expectExceptionObject(new \DomainException('Le tour de Akodo a déjà été joué.'));
        $engine->expectTurn($battle, $a, 1);
    }

    public function testExpectTurnRefusesATurnOfAPreviousRound(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $this->begin($engine, $battle, $a, $b);
        $engine->playTurn($battle, $a, Combatant::STANCE_ATTACK, [2], ['attacks' => [['attack' => 5]]]);
        $engine->playTurn($battle, $b, Combatant::STANCE_ATTACK, [1], ['attacks' => [['attack' => 5]]]);

        $this->assertSame($a, $engine->current($battle));
        $this->expectExceptionObject(new \DomainException('Le tour de Akodo a déjà été joué.'));
        $engine->expectTurn($battle, $a, 1);
    }

    public function testStanceTargetNumbers(): void
    {
        [$engine, $battle, $a, $b] = $this->duel(Battle::MODE_AUTO);
        $engine->start($battle);

        $engine->setStance($battle, $a, Combatant::STANCE_ASSAULT, false);
        $this->assertSame(10, $a->getStanceTn());

        $engine->setStance($battle, $b, Combatant::STANCE_DEFENSE, false);
        $this->assertSame(24, $b->getStanceTn());

        $this->faces = [5, 5, 5, 5, 5];
        $engine->setStance($battle, $a, Combatant::STANCE_DODGE, false);
        $this->assertSame(37, $a->getStanceTn());
    }

    public function testManualDodgeStanceNeedsTheDodgeRollInFullPlay(): void
    {
        [$engine, $battle, $a] = $this->duel(Battle::MODE_MANUAL);
        $battle->setPlayMode(Battle::PLAY_FULL);
        $engine->start($battle);

        $engine->setStance($battle, $a, Combatant::STANCE_DODGE, false, '12');
        $this->assertGreaterThan(12, $a->getStanceTn());

        $this->expectExceptionObject(new \DomainException("Saisissez le résultat du jet d'Esquive."));
        $engine->setStance($battle, $a, Combatant::STANCE_DODGE, false);
    }

    public function testManualDodgeStanceNeedsNoRollInQuickPlay(): void
    {
        [$engine, $battle, $a] = $this->duel(Battle::MODE_MANUAL);
        $battle->setPlayMode(Battle::PLAY_QUICK);
        $engine->start($battle);

        $engine->setStance($battle, $a, Combatant::STANCE_DODGE, false);
        $this->assertSame(Combatant::STANCE_DODGE, $a->getStance());
        $this->assertSame(20, $a->getStanceTn());

        $engine->setStance($battle, $a, Combatant::STANCE_DODGE, false, '12');
        $this->assertSame(20, $a->getStanceTn());
    }

    public function testAutomaticDodgeStanceRollsNothingInQuickPlay(): void
    {
        [$engine, $battle, $a] = $this->duel(Battle::MODE_AUTO);
        $battle->setPlayMode(Battle::PLAY_QUICK);
        $engine->start($battle);
        $this->faces = [5, 5, 5, 5, 5];

        $engine->setStance($battle, $a, Combatant::STANCE_DODGE, false);

        $this->assertSame(20, $a->getStanceTn());
        $this->assertSame([5, 5, 5, 5, 5], $this->faces);
        $this->assertNull(end($this->events)->getPayload()['roll']);
    }

    public function testAutomaticDodgeStanceRollsInFullPlay(): void
    {
        [$engine, $battle, $a] = $this->duel(Battle::MODE_AUTO);
        $engine->start($battle);
        $this->faces = [5, 5, 5, 5, 5];

        $engine->setStance($battle, $a, Combatant::STANCE_DODGE, false);

        $this->assertSame(37, $a->getStanceTn());
        $this->assertNotNull(end($this->events)->getPayload()['roll']);
    }

    public function testRoundOneLocksTheStanceAndRoundTwoOpensItAtTheTurn(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $engine->start($battle);
        $engine->setStance($battle, $a, Combatant::STANCE_DEFENSE, false);
        $engine->openInitiative($battle);
        $engine->setInitiative($battle, $a, 30);
        $engine->setInitiative($battle, $b, 12);

        $this->assertFalse($engine->canChangeStance($battle, $a));
        $engine->playTurn($battle, $a, Combatant::STANCE_ASSAULT, [2], ['attacks' => [['attack' => 5]]]);
        $this->assertSame(Combatant::STANCE_DEFENSE, $a->getStance());

        $engine->setStance($battle, $b, Combatant::STANCE_CENTER, true);
        $this->assertSame(Combatant::STANCE_CENTER, $b->getStance());
        $engine->playTurn($battle, $b, Combatant::STANCE_ATTACK, []);

        $this->assertSame(2, $battle->getRound());
        $this->assertTrue($engine->canChangeStance($battle, $a));
        $this->assertFalse($engine->canChangeStance($battle, $b));
        $engine->playTurn($battle, $a, Combatant::STANCE_ASSAULT, [2], ['attacks' => [['attack' => 5]]]);
        $this->assertSame(Combatant::STANCE_ASSAULT, $a->getStance());
    }

    public function testStanceRefusedOutsideItsWindowWithoutBypass(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $this->begin($engine, $battle, $a, $b);

        $this->expectException(\DomainException::class);
        $engine->setStance($battle, $a, Combatant::STANCE_ASSAULT, false);
    }

    public function testQuickModePassesTurnsAndRefusesAttacks(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $battle->setPlayMode(Battle::PLAY_QUICK);
        $this->begin($engine, $battle, $a, $b);

        $engine->nextTurn($battle);
        $this->assertTrue($a->isPlayed());
        $this->assertSame($b, $engine->current($battle));

        $engine->nextTurn($battle);
        $this->assertSame(2, $battle->getRound());
        $this->assertSame($a, $engine->current($battle));

        $this->expectException(\DomainException::class);
        $engine->playTurn($battle, $a, Combatant::STANCE_ATTACK, [2], ['attacks' => [['attack' => 5]]]);
    }

    public function testAdjustWoundsHealsKnocksOutAndWins(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $battle->setPlayMode(Battle::PLAY_QUICK);
        $this->begin($engine, $battle, $a, $b);

        $engine->adjust($battle, $b, 'wounds', 10);
        $payload = end($this->events)->getPayload();
        $this->assertSame(BattleEvent::WOUNDS_ADJUSTED, end($this->events)->getType());
        $this->assertSame(['index', 'label', 'out'], array_keys($payload['woundLevel']));
        $this->assertSame($payload['woundLevel']['label'], $payload['level']);

        $engine->adjust($battle, $b, 'wounds', -4);
        $this->assertSame(6, $b->getWounds());

        $engine->adjust($battle, $b, 'wounds', -20);
        $this->assertSame(0, $b->getWounds());

        $engine->adjust($battle, $b, 'wounds', 40);
        $this->assertTrue($b->isOut());
        $this->assertSame(Battle::STATUS_FINISHED, $battle->getStatus());
        $this->assertSame(Combatant::SIDE_A, $battle->getWinnerSide());
    }

    public function testKnockingOutTheLastWaitingCombatantStartsTheNextRound(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $battle->setPlayMode(Battle::PLAY_QUICK);
        $c = $this->combatant($battle, 3, Combatant::SIDE_B, 'Shosuro')->setQuickStats(self::QUICK_STATS);
        $engine->start($battle);
        $engine->openInitiative($battle);
        $engine->setInitiative($battle, $a, 30);
        $engine->setInitiative($battle, $b, 20);
        $engine->setInitiative($battle, $c, 10);
        $engine->nextTurn($battle);
        $engine->nextTurn($battle);

        $this->assertSame($c, $engine->current($battle));
        $engine->adjust($battle, $c, 'wounds', 40);

        $this->assertTrue($c->isOut());
        $this->assertSame(2, $battle->getRound());
        $this->assertSame($a, $engine->current($battle));
    }

    public function testNextTurnStartsTheNextRoundWhenNobodyIsLeftToPlay(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $battle->setPlayMode(Battle::PLAY_QUICK);
        $this->begin($engine, $battle, $a, $b);
        $a->setPlayed(true);
        $b->setPlayed(true);

        $engine->nextTurn($battle);

        $this->assertSame(2, $battle->getRound());
        $this->assertSame($a, $engine->current($battle));
    }

    public function testAdjustVoidStaysWithinTheVoidRing(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $this->begin($engine, $battle, $a, $b);

        $engine->adjust($battle, $a, 'void', 1);
        $engine->adjust($battle, $a, 'void', 1);
        $this->assertSame(2, $a->getVoidSpent());

        $engine->adjust($battle, $a, 'void', -1);
        $this->assertSame(1, $a->getVoidSpent());

        $engine->adjust($battle, $a, 'void', 1);
        $this->expectException(\DomainException::class);
        $engine->adjust($battle, $a, 'void', 1);
    }

    public function testAttackModifiersByStance(): void
    {
        [$engine, $battle, $a] = $this->duel();
        $battle->setRound(1);

        $this->assertSame([7, 4, 0], $engine->attackFormula($a, Combatant::STANCE_ASSAULT));
        $this->assertSame([5, 3, -4], $engine->attackFormula($a, Combatant::STANCE_DEFENSE));
    }

    public function testCenterBoostsNextRound(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $engine->start($battle);
        $engine->openInitiative($battle);
        $engine->setInitiative($battle, $a, 12);
        $engine->setInitiative($battle, $b, 15);
        $engine->playTurn($battle, $b, Combatant::STANCE_ATTACK, [1], ['attacks' => [['attack' => 1]]]);
        $engine->playTurn($battle, $a, Combatant::STANCE_ATTACK, [2], ['attacks' => [['attack' => 1]]]);

        $engine->playTurn($battle, $b, Combatant::STANCE_ATTACK, [1], ['attacks' => [['attack' => 1]]]);
        $engine->playTurn($battle, $a, Combatant::STANCE_CENTER, []);

        $this->assertSame(3, $battle->getRound());
        $this->assertSame($a, $engine->current($battle));
        $this->assertSame([7, 4, 2], $engine->attackFormula($a, Combatant::STANCE_ATTACK));
    }

    public function testCenterTakenBeforeRoundOneBoostsRoundTwo(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $engine->start($battle);
        $engine->setStance($battle, $a, Combatant::STANCE_CENTER, false);
        $engine->openInitiative($battle);
        $engine->setInitiative($battle, $a, 12);
        $engine->setInitiative($battle, $b, 15);

        $this->assertSame(1, $battle->getRound());
        $this->assertFalse($a->isCentered(1));
        $this->assertSame(12, $a->getEffectiveInitiative(1));
        $this->assertSame([5, 3, 0], $engine->attackFormula($a, Combatant::STANCE_ATTACK));
        $this->assertSame(0, $engine->allowedAttacks($a, $a->getStance()));

        $engine->playTurn($battle, $b, Combatant::STANCE_ATTACK, [1], ['attacks' => [['attack' => 1]]]);
        $engine->playTurn($battle, $a, Combatant::STANCE_ATTACK, []);

        $this->assertSame(2, $battle->getRound());
        $this->assertSame(22, $a->getEffectiveInitiative(2));
        $this->assertSame($a, $engine->current($battle));
        $this->assertSame([7, 4, 2], $engine->attackFormula($a, Combatant::STANCE_ATTACK));
    }

    public function testCenterLeftDuringTheStancePhaseGivesNoBonus(): void
    {
        [$engine, $battle, $a] = $this->duel();
        $engine->start($battle);
        $engine->setStance($battle, $a, Combatant::STANCE_CENTER, false);
        $engine->setStance($battle, $a, Combatant::STANCE_ATTACK, false);

        $this->assertFalse($a->isCentered(2));
    }

    public function testDodgeFormula(): void
    {
        [$engine, , $a] = $this->duel();

        $this->assertSame([5, 3, 2], $engine->dodgeFormula($a));
    }

    public function testAllowedAttacksByStance(): void
    {
        [$engine, , $a] = $this->duel();

        $this->assertSame(1, $engine->allowedAttacks($a, Combatant::STANCE_ATTACK));
        $this->assertSame(1, $engine->allowedAttacks($a, Combatant::STANCE_DEFENSE));
        $this->assertSame(0, $engine->allowedAttacks($a, Combatant::STANCE_DODGE));
        $this->assertSame(0, $engine->allowedAttacks($a, Combatant::STANCE_CENTER));
    }

    public function testOnlyTheCurrentCombatantCanPlay(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $this->begin($engine, $battle, $a, $b);

        $this->expectException(\DomainException::class);
        $engine->playTurn($battle, $b, Combatant::STANCE_ATTACK, [1], ['attacks' => [['attack' => 5]]]);
    }

    public function testDefenseAllowsOneTargetOnly(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $this->begin($engine, $battle, $a, $b);

        $this->expectException(\DomainException::class);
        $engine->playTurn($battle, $a, Combatant::STANCE_DEFENSE, [2, 2]);
    }

    public function testManualModeRequiresTheRollResult(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $this->begin($engine, $battle, $a, $b);

        $this->expectException(\DomainException::class);
        $engine->playTurn($battle, $a, Combatant::STANCE_ATTACK, [2]);
    }

    /**
     * @dataProvider invalidManualRolls
     */
    public function testManualModeRefusesInvalidRolls(string $stance, array $manual): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $this->begin($engine, $battle, $a, $b);
        $battle->setRound(2);

        $this->expectException(\DomainException::class);
        $engine->playTurn($battle, $a, $stance, $stance === Combatant::STANCE_DODGE ? [] : [2], $manual);
    }

    public function invalidManualRolls(): array
    {
        return [
            'attaque trop haute' => [Combatant::STANCE_ATTACK, ['attacks' => [['attack' => BattleEngine::MAX_TOTAL + 1]]]],
            'attaque trop basse' => [Combatant::STANCE_ATTACK, ['attacks' => [['attack' => BattleEngine::MIN_TOTAL - 1]]]],
            'attaque décimale' => [Combatant::STANCE_ATTACK, ['attacks' => [['attack' => '12.5']]]],
            'dégâts trop hauts' => [Combatant::STANCE_ATTACK, ['attacks' => [['attack' => 50, 'damage' => 100000]]]],
            'esquive tableau' => [Combatant::STANCE_DODGE, ['dodge' => [12]]],
            'esquive trop haute' => [Combatant::STANCE_DODGE, ['dodge' => 999]],
            'jet scalaire' => [Combatant::STANCE_ATTACK, ['attacks' => ['abc']]],
            'liste scalaire' => [Combatant::STANCE_ATTACK, ['attacks' => 'abc']],
        ];
    }

    /**
     * @dataProvider invalidInitiatives
     */
    public function testManualInitiativeRefusesInvalidValues($value): void
    {
        [$engine, $battle, $a] = $this->duel();
        $engine->start($battle);
        $engine->openInitiative($battle);

        $this->expectException(\DomainException::class);
        $engine->setInitiative($battle, $a, $value);
    }

    public function invalidInitiatives(): array
    {
        return [
            'absente' => [null],
            'vide' => [''],
            'tableau' => [[30]],
            'hors smallint' => [40000],
            'trop haute' => [BattleEngine::MAX_TOTAL + 1],
        ];
    }

    public function testManualInitiativeAcceptsANegativeTotal(): void
    {
        [$engine, $battle, $a] = $this->duel();
        $engine->start($battle);
        $engine->openInitiative($battle);

        $engine->setInitiative($battle, $a, '-4');

        $this->assertSame(-4, $a->getInitiative());
    }

    /**
     * @dataProvider invalidCorrections
     */
    public function testCorrectionRefusesInvalidValues(string $field, $value): void
    {
        [$engine, $battle, $a] = $this->duel();

        $this->expectException(\DomainException::class);
        $engine->correct($battle, $a, $field, $value);
    }

    public function invalidCorrections(): array
    {
        return [
            'initiative hors smallint' => ['initiative', 40000],
            'ND tableau' => ['tn', [20]],
            'posture tableau' => ['stance', ['attack']],
            'blessures texte' => ['wounds', 'abc'],
            'blessures décimales' => ['wounds', '2.5'],
            'blessures tableau' => ['wounds', [3]],
            'blessures hors limite' => ['wounds', BattleEngine::MAX_TOTAL + 1],
        ];
    }

    public function testCorrectingWoundsNeverGoesBelowZero(): void
    {
        [$engine, $battle, $a] = $this->duel();

        $engine->correct($battle, $a, 'wounds', '-3');

        $this->assertSame(0, $a->getWounds());
    }

    public function testCorrectingWoundsCanEndTheBattle(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $this->begin($engine, $battle, $a, $b);

        $engine->correct($battle, $b, 'wounds', 36);

        $this->assertTrue($b->isOut());
        $this->assertSame(Battle::STATUS_FINISHED, $battle->getStatus());
    }

    public function testFinishedBattleRefusesCorrection(): void
    {
        [$engine, $battle, $a] = $this->duel();
        $engine->end($battle, Battle::WINNER_NONE);

        $this->expectException(\DomainException::class);
        $engine->correct($battle, $a, 'wounds', 3);
    }

    public function testFinishedBattleRefusesReset(): void
    {
        [$engine, $battle] = $this->duel();
        $engine->end($battle, Battle::WINNER_NONE);

        $this->expectException(\DomainException::class);
        $engine->reset($battle);
    }

    public function testResetKeepsKnockedOutCharacters(): void
    {
        [$engine, $battle, $a, $b] = $this->duel();
        $this->combatant($battle, 3, Combatant::SIDE_B, 'Shosuro');
        $this->begin($engine, $battle, $a, $b);
        $engine->setInitiative($battle, $battle->getCombatant(3), 5);
        $engine->correct($battle, $b, 'wounds', 36);

        $engine->reset($battle);

        $this->assertTrue($b->isOut());
        $this->assertFalse($a->isOut());
        $this->assertNull($a->getInitiative());
        $this->assertSame(Battle::STATUS_WAITING, $battle->getStatus());
    }

    private function engine(): BattleEngine
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(function ($event) {
            $this->events[] = $event;
        });

        $stats = new CharacterStats(new XpRanker($this->createMock(PersonnageRepository::class)), new SheetReader());
        $dice = new DiceRoller(function () {
            return array_shift($this->faces) ?? 1;
        });

        return new BattleEngine($entityManager, $stats, $dice);
    }

    private function duel(string $mode = Battle::MODE_MANUAL, array $statsA = [], array $statsB = []): array
    {
        $battle = $this->battle($mode);
        $a = $this->combatant($battle, 1, Combatant::SIDE_A, 'Akodo')->setQuickStats($statsA + self::QUICK_STATS);
        $b = $this->combatant($battle, 2, Combatant::SIDE_B, 'Bayushi')->setQuickStats($statsB + self::QUICK_STATS);

        return [$this->engine(), $battle, $a, $b];
    }

    private function begin(BattleEngine $engine, Battle $battle, Combatant $first, Combatant $second): void
    {
        $engine->start($battle);
        $engine->openInitiative($battle);
        $engine->setInitiative($battle, $first, 30);
        $engine->setInitiative($battle, $second, 12);
    }

    private function battle(string $mode): Battle
    {
        return (new Battle())->setTitle('Duel')->setMode($mode)->setPlayMode(Battle::PLAY_FULL);
    }

    private function combatant(Battle $battle, int $id, string $side, string $name, ?Personnage $character = null): Combatant
    {
        $character = $character ?? $this->newCharacter();
        $character->setPrenom($name);
        $combatant = (new Combatant())->setSide($side)->setPersonnage($character)->setQuickStats(self::QUICK_STATS);
        $this->entity(Combatant::class, ['id' => $id], $combatant);
        $battle->addCombatant($combatant);

        return $combatant;
    }

    private function sheetCharacter(int $wounds): Personnage
    {
        $sheet = new FichePersonnage();

        foreach (array_keys(Ring::TRAIT_LABELS) as $trait) {
            $sheet->{'set' . ucfirst($trait)}(2);
        }

        $sheet->setWoundsTaken($wounds);
        $character = $this->newCharacter();
        $character->setFichePersonnage($sheet);

        return $character;
    }

    private function types(): array
    {
        return array_map(function (BattleEvent $event) {
            return $event->getType();
        }, $this->events);
    }
}
