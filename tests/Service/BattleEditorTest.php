<?php

namespace App\Tests\Service;

use App\Entity\Battle;
use App\Entity\Combatant;
use App\Entity\Personnage;
use App\Entity\PlayState;
use App\Entity\Stage;
use App\Service\BattleEditor;
use App\Service\BattleEngine;
use App\Service\CharacterStats;
use App\Service\FileHandler;
use App\Service\ScenePlayer;
use App\Tests\EntityFactoryTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Validator\Validation;

class BattleEditorTest extends TestCase
{
    use EntityFactoryTrait;

    private $entityManager;
    private $stats;
    private $battleEngine;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->stats = $this->createMock(CharacterStats::class);
        $this->battleEngine = $this->createMock(BattleEngine::class);
    }

    public function testCreateFromCastPutsTheLeftSideInCampAAndTheRightSideInCampB(): void
    {
        $hero = new Personnage();
        $villain = new Personnage();
        $this->entityManager->expects($this->once())->method('persist')->with($this->isInstanceOf(Battle::class));
        $this->entityManager->expects($this->once())->method('flush');

        $battle = $this->editor()->createFromCast('Combat : Le pont', [
            ['character' => $hero, 'known' => true, 'side' => PlayState::LEFT],
            ['character' => $villain, 'known' => false, 'side' => PlayState::RIGHT],
        ]);

        $this->assertSame('Combat : Le pont', $battle->getTitle());
        $this->assertSame([$hero], array_map(fn (Combatant $combatant) => $combatant->getPersonnage(), $battle->getSide(Combatant::SIDE_A)));
        $this->assertSame([$villain], array_map(fn (Combatant $combatant) => $combatant->getPersonnage(), $battle->getSide(Combatant::SIDE_B)));
    }

    public function testCreateFromCastKeepsTheStageOfTheScene(): void
    {
        $stage = new Stage();

        $battle = $this->editor()->createFromCast('Combat', $this->duelCast(), $stage);

        $this->assertSame($stage, $battle->getStage());
    }

    public function testCreateFromCastShortensALongTitle(): void
    {
        $battle = $this->editor()->createFromCast('Combat : ' . str_repeat('é', Battle::TITLE_MAX_LENGTH), $this->duelCast());

        $this->assertSame(Battle::TITLE_MAX_LENGTH, mb_strlen($battle->getTitle()));
        $this->assertStringStartsWith('Combat : é', $battle->getTitle());
    }

    public function testBattleTitleIsLimitedToTheColumnLength(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAnnotationMapping(true)->addDefaultDoctrineAnnotationReader()->getValidator();

        $this->assertCount(0, $validator->validateProperty((new Battle())->setTitle(str_repeat('a', Battle::TITLE_MAX_LENGTH)), 'title'));
        $this->assertCount(1, $validator->validateProperty((new Battle())->setTitle(str_repeat('a', Battle::TITLE_MAX_LENGTH + 1)), 'title'));
    }

    public function testCreateFromCastRefusesAnEmptySide(): void
    {
        $this->entityManager->expects($this->never())->method('persist');
        $this->expectException(\DomainException::class);

        $this->editor()->createFromCast('Combat', [
            ['character' => new Personnage(), 'known' => true, 'side' => PlayState::LEFT],
        ]);
    }

    public function testCreateFromCastSavesNothingWhenTheBattleCannotStart(): void
    {
        $this->battleEngine->method('assertStartable')->willThrowException(new \DomainException("Le camp B n'a aucun personnage en état de combattre."));
        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->never())->method('flush');
        $this->expectException(\DomainException::class);

        $this->editor()->createFromCast('Combat', $this->duelCast());
    }

    public function testCreateFromCastChecksThatTheBattleCanStart(): void
    {
        $this->battleEngine->expects($this->once())->method('assertStartable')->with($this->isInstanceOf(Battle::class));
        $this->entityManager->expects($this->once())->method('persist')->with($this->isInstanceOf(Battle::class));

        $battle = $this->editor()->createFromCast('Combat', $this->duelCast());

        $this->assertSame(Battle::STATUS_WAITING, $battle->getStatus());
    }

    public function testSaveIgnoresQuickStatsThatAreNotText(): void
    {
        $villain = $this->character(2)->setPrenom('Bayushi');
        $battle = $this->entity(Battle::class, ['id' => 1], new Battle());
        $combatant = $this->entity(Combatant::class, ['id' => 7], (new Combatant())->setPersonnage($villain)->setSide(Combatant::SIDE_B));
        $battle->addCombatant($combatant);

        $saved = $this->editor()->save($battle, $this->form([], [$villain]), [7 => ['nd' => ['25'], 'attack' => ' 5g3 ', 'terre' => '']], false);

        $this->assertTrue($saved);
        $this->assertSame(['attack' => '5g3'], $combatant->getQuickStats());
    }

    public function testSaveRefusesACharacterInBothCamps(): void
    {
        $hero = $this->character(1)->setPrenom('Akodo');
        $form = $this->form([$hero], [$hero]);
        $form->get('sideB')->expects($this->once())->method('addError')->with(new FormError('Akodo est dans les deux camps.'));
        $this->entityManager->expects($this->never())->method('flush');
        $battle = new Battle();

        $this->assertFalse($this->editor()->save($battle, $form, [], false));
        $this->assertCount(0, $battle->getCombatants());
    }

    public function testSaveRefusesNewParticipantsDuringALiveBattle(): void
    {
        $hero = $this->character(1)->setPrenom('Akodo');
        $villain = $this->character(2)->setPrenom('Bayushi');
        $battle = (new Battle())->setStatus(Battle::STATUS_STARTED);
        $battle->addCombatant((new Combatant())->setPersonnage($hero)->setSide(Combatant::SIDE_A));
        $battle->addCombatant((new Combatant())->setPersonnage($villain)->setSide(Combatant::SIDE_B));
        $form = $this->form([$hero], [$villain, $this->character(3)->setPrenom('Shosuro')]);
        $form->get('sideA')->expects($this->once())->method('addError')->with(new FormError('Réinitialisez le combat avant de changer ses participants.'));
        $this->entityManager->expects($this->never())->method('flush');

        $this->assertFalse($this->editor()->save($battle, $form, [], false));
        $this->assertCount(2, $battle->getCombatants());
    }

    public function testSaveRefusesASideSwapDuringALiveBattle(): void
    {
        $hero = $this->character(1)->setPrenom('Akodo');
        $villain = $this->character(2)->setPrenom('Bayushi');
        $battle = (new Battle())->setStatus(Battle::STATUS_PAUSED);
        $battle->addCombatant((new Combatant())->setPersonnage($hero)->setSide(Combatant::SIDE_A));
        $battle->addCombatant((new Combatant())->setPersonnage($villain)->setSide(Combatant::SIDE_B));
        $form = $this->form([$villain], [$hero]);
        $form->get('sideA')->expects($this->once())->method('addError');

        $this->assertFalse($this->editor()->save($battle, $form, [], false));
        $this->assertSame([$hero], array_map(fn (Combatant $combatant) => $combatant->getPersonnage(), $battle->getSide(Combatant::SIDE_A)));
    }

    private function editor(): BattleEditor
    {
        return new BattleEditor(
            $this->entityManager,
            $this->createMock(FileHandler::class),
            $this->stats,
            $this->createMock(ScenePlayer::class),
            $this->battleEngine,
        );
    }

    private function duelCast(): array
    {
        return [
            ['character' => new Personnage(), 'known' => true, 'side' => PlayState::LEFT],
            ['character' => new Personnage(), 'known' => true, 'side' => PlayState::RIGHT],
        ];
    }

    private function form(array $sideA, array $sideB): FormInterface
    {
        $fields = [];

        foreach (['sideA' => $sideA, 'sideB' => $sideB, 'background' => null] as $name => $data) {
            $fields[$name] = $this->createMock(FormInterface::class);
            $fields[$name]->method('getData')->willReturn($data);
        }

        $form = $this->createMock(FormInterface::class);
        $form->method('get')->willReturnCallback(fn (string $name) => $fields[$name]);

        return $form;
    }
}
