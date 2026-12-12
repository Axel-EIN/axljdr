<?php

namespace App\Tests\Service;

use App\Entity\Classe;
use App\Entity\Combatant;
use App\Entity\Competence;
use App\Entity\FichePersonnage;
use App\Entity\Objet;
use App\Entity\Personnage;
use App\Entity\Ring;
use App\Repository\PersonnageRepository;
use App\Service\CharacterStats;
use App\Service\SheetReader;
use App\Service\XpRanker;
use App\Tests\EntityFactoryTrait;
use PHPUnit\Framework\TestCase;

class CharacterStatsTest extends TestCase
{
    use EntityFactoryTrait;

    private CharacterStats $stats;

    protected function setUp(): void
    {
        $this->stats = new CharacterStats(new XpRanker($this->createMock(PersonnageRepository::class)), new SheetReader());
    }

    public function testSheetFormulas(): void
    {
        $stats = $this->stats->ofSheet($this->bushiSheet());

        $this->assertSame([6, 3, -4], $stats['initiative']);
        $this->assertSame(23, $stats['nd']);
        $this->assertSame([8, 4], $stats['attack']);
        $this->assertSame([6, 2], $stats['damage']);
        $this->assertSame(3, $stats['reduction']);
        $this->assertSame(2, $stats['defense']);
        $this->assertSame(3, $stats['reflexes']);
        $this->assertSame(['terre' => 2, 'air' => 2, 'eau' => 2, 'feu' => 2, 'vide' => 2], $stats['rings']);
        $this->assertSame(2, $stats['attacks']);
        $this->assertSame(35, $stats['maxWounds']);
    }

    public function testOutOfBoundsModifiersAreCapped(): void
    {
        $capped = $this->bushiSheet()
            ->setInitiativeModifier(FichePersonnage::MODIFIER_MAX)
            ->setNdModifier(FichePersonnage::MODIFIER_MIN)
            ->setReductionModifier(FichePersonnage::MODIFIER_MAX)
            ->setAttaqueModifier('10g10')
            ->setDmgModifier('0g10');
        $excessive = $this->bushiSheet()
            ->setInitiativeModifier(999)
            ->setNdModifier(-999)
            ->setReductionModifier(999)
            ->setAttaqueModifier('99g99')
            ->setDmgModifier('-5g99');

        $expected = $this->stats->ofSheet($capped);
        $stats = $this->stats->ofSheet($excessive);

        foreach (['initiative', 'nd', 'reduction', 'attack', 'damage'] as $key) {
            $this->assertSame($expected[$key], $stats[$key], $key);
        }
    }

    public function testBushiBelowRankThreeAttacksOnce(): void
    {
        $sheet = $this->bushiSheet();
        $sheet->setCreationExp(40);

        $this->assertSame(1, $this->stats->ofSheet($sheet)['attacks']);
    }

    public function testCombatantReadsWoundsFromTheSheet(): void
    {
        $sheet = $this->bushiSheet();
        $sheet->setWoundsTaken(35);
        $combatant = (new Combatant())->setPersonnage($sheet->getPersonnage());

        $stats = $this->stats->of($combatant);

        $this->assertSame(35, $stats['wounds']);
        $this->assertTrue($stats['woundLevel']['out']);
    }

    public function testQuickStats(): void
    {
        $stats = $this->stats->ofQuickStats($this->newCharacter(), ['nd' => '15', 'initiative' => '4g2', 'attack' => '5g3', 'damage' => '3g2', 'terre' => '3']);

        $this->assertSame(15, $stats['nd']);
        $this->assertSame([4, 2, 0], $stats['initiative']);
        $this->assertSame([5, 3], $stats['attack']);
        $this->assertSame([3, 2], $stats['damage']);
        $this->assertSame(3, $stats['rings']['terre']);
        $this->assertSame(52, $stats['maxWounds']);
    }

    public function testQuickStatsUseTheDefaultsForMissingValues(): void
    {
        $stats = $this->stats->ofQuickStats($this->newCharacter(), ['nd' => '25']);

        $this->assertSame(25, $stats['nd']);
        $this->assertSame([5, 3, 0], $stats['initiative']);
        $this->assertSame([6, 3], $stats['attack']);
        $this->assertSame([6, 2], $stats['damage']);
        $this->assertSame(3, $stats['rings']['terre']);
        $this->assertSame(3, $stats['rings']['air']);
        $this->assertSame(2, $stats['rings']['vide']);
        $this->assertSame(3, $stats['reflexes']);
        $this->assertSame(0, $stats['reduction']);
        $this->assertSame(1, $stats['defense']);
    }

    public function testQuickStatsErrors(): void
    {
        $this->assertSame([], $this->stats->quickStatsErrors(null));
        $this->assertSame(['Attaque (XgY)', 'Réduction'], $this->stats->quickStatsErrors([
            'nd' => '15', 'initiative' => '4g2', 'attack' => 'cinq', 'damage' => '3g2', 'terre' => '2', 'reduction' => 'x',
        ]));
    }

    public function testWoundLevels(): void
    {
        $this->assertSame('Indemne', FichePersonnage::woundLevelOf(2, 10)['label']);
        $this->assertSame('Égratigné', FichePersonnage::woundLevelOf(2, 11)['label']);
        $this->assertSame('Épuisé', FichePersonnage::woundLevelOf(2, 34)['label']);
        $this->assertFalse(FichePersonnage::woundLevelOf(2, 34)['out']);
        $this->assertTrue(FichePersonnage::woundLevelOf(2, 35)['out']);
        $this->assertSame(35, FichePersonnage::knockOutWoundsOf(2));
    }

    public function testHealthWithoutSheet(): void
    {
        $this->assertSame(['maxHp' => null, 'hp' => null, 'woundLevel' => null], CharacterStats::healthOf(null));
    }

    public function testHealthGivesRemainingHp(): void
    {
        $health = CharacterStats::healthOf($this->woundedSheet(11));

        $this->assertSame(35, $health['maxHp']);
        $this->assertSame(24, $health['hp']);
        $this->assertSame('Égratigné', $health['woundLevel']['label']);
        $this->assertFalse($health['woundLevel']['out']);
    }

    public function testHpNeverGoesBelowZero(): void
    {
        $health = CharacterStats::healthOf($this->woundedSheet(50));

        $this->assertSame(0, $health['hp']);
        $this->assertTrue($health['woundLevel']['out']);
    }

    public function testHealthUsesTheKnockOutThresholdOfTheBattle(): void
    {
        $health = CharacterStats::healthOf($this->woundedSheet(35));

        $this->assertSame(FichePersonnage::knockOutWoundsOf(2), $health['maxHp']);
        $this->assertSame(0, $health['hp']);
        $this->assertSame('Hors de combat', $health['woundLevel']['label']);
        $this->assertTrue($health['woundLevel']['out']);
    }

    public function testHealthKeepsHpBeforeTheKnockOutThreshold(): void
    {
        $health = CharacterStats::healthOf($this->woundedSheet(34));

        $this->assertSame(1, $health['hp']);
        $this->assertFalse($health['woundLevel']['out']);
    }

    private function woundedSheet(int $wounds): FichePersonnage
    {
        $sheet = new FichePersonnage();

        foreach (array_keys(Ring::TRAIT_LABELS) as $trait) {
            $sheet->{'set' . ucfirst($trait)}(2);
        }

        return $sheet->setWoundsTaken($wounds);
    }

    private function bushiSheet(): FichePersonnage
    {
        $sheet = new FichePersonnage();
        $sheet->setCreationExp(140);

        foreach (array_keys(Ring::TRAIT_LABELS) as $trait) {
            $sheet->{'set' . ucfirst($trait)}(2);
        }

        $sword = $this->entity(Objet::class, ['id' => 1, 'nom' => 'Tetsubo', 'vd' => '3g2', 'type' => CharacterStats::HEAVY_WEAPON]);
        $armor = $this->entity(Objet::class, ['id' => 2, 'nom' => 'Armure', 'ndArmure' => 5, 'reduction' => 2]);
        $kenjutsu = $this->entity(Competence::class, ['id' => 10, 'nom' => 'Kenjutsu']);
        $defense = $this->entity(Competence::class, ['id' => 11, 'nom' => CharacterStats::DEFENSE_SKILL]);

        $sheet->setReflexes(3)->setAgilite(4)->setForceStat(3)
            ->setInitiativeModifier(1)
            ->setAttaqueModifier('1g0')
            ->setReductionModifier(1)
            ->setArmeActuelle($sword)
            ->setArmure($armor)
            ->setCompCombatActuelle($kenjutsu)
            ->setCompetence1($defense)->setValeur1(2)
            ->setCompetence2($kenjutsu)->setValeur2(3);

        $character = $this->newCharacter();
        $character->setClasse($this->entity(Classe::class, ['id' => 1, 'nom' => CharacterStats::BUSHI]));
        $character->setFichePersonnage($sheet);

        return $sheet;
    }
}
