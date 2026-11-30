<?php

namespace App\Tests\Service;

use App\Entity\Avantage;
use App\Entity\Classe;
use App\Entity\Competence;
use App\Entity\FichePersonnage;
use App\Entity\Objet;
use App\Entity\Personnage;
use App\Entity\Ring;
use App\Repository\ObjetRepository;
use App\Repository\PersonnageRepository;
use App\Service\SheetRules;
use App\Service\XpRanker;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;

class SheetRulesTest extends TestCase
{
    private Objet $bareHands;
    private SheetRules $rules;

    protected function setUp(): void
    {
        $this->bareHands = $this->object(1, 'Mains Nues / Corps', 'OBJET');

        $objectRepository = $this->createMock(ObjetRepository::class);
        $objectRepository->method('findBareHands')->willReturn($this->bareHands);

        $this->rules = new SheetRules(new XpRanker($this->createMock(PersonnageRepository::class)), $objectRepository);
    }

    public function testValidSheetHasNoViolation(): void
    {
        $sheet = $this->sheet(40);
        $weapon = $this->object(2, 'Katana', 'ARME');
        $armor = $this->object(3, 'Armure Légère', 'ARMURE');
        $sheet->addInventoryItem($weapon)->addInventoryItem($armor)->setArmeActuelle($weapon)->setArmure($armor);
        $sheet->setCompetence1($this->skill('Kenjutsu'))->setValeur1(3)->setCompEcole1(2);

        $this->assertSame([], $this->rules->violations($sheet, []));
    }

    public function testSpentXpAboveAvailableXp(): void
    {
        $sheet = $this->sheet(10);
        $sheet->setVide(3);

        $this->assertSame(['Les XP dépensés (18) dépassent les XP disponibles (10).'], $this->rules->violations($sheet, []));
    }

    public function testSchoolSkillAboveMaximum(): void
    {
        $sheet = $this->sheet(100);
        $sheet->setCompetence1($this->skill('Kenjutsu'))->setValeur1(10)->setCompEcole1(10);

        $this->assertSame(
            ["La compétence Kenjutsu reçoit 10 rangs offerts par l'école : le maximum est 2."],
            $this->rules->violations($sheet, [])
        );
    }

    public function testTraitOutOfRange(): void
    {
        $sheet = $this->sheet(1000);
        $sheet->setAgilite(11);

        $this->assertContains('Le trait Agilité doit être compris entre 1 et 10.', $this->rules->violations($sheet, []));
    }

    public function testWeaponOutsideInventory(): void
    {
        $sheet = $this->sheet(40);
        $sheet->setArmeActuelle($this->object(2, 'Katana', 'ARME'));

        $this->assertSame(["L'arme Katana n'est pas dans l'inventaire."], $this->rules->violations($sheet, []));
    }

    public function testArmorOfWrongCategory(): void
    {
        $sheet = $this->sheet(40);
        $weapon = $this->object(2, 'Katana', 'ARME');
        $sheet->addInventoryItem($weapon)->setArmure($weapon);

        $this->assertSame(["L'armure Katana n'est pas dans l'inventaire."], $this->rules->violations($sheet, []));
    }

    public function testBareHandsAndKeptEquipmentAreAllowed(): void
    {
        $sheet = $this->sheet(40);
        $armor = $this->object(3, 'Armure Légère', 'ARMURE');
        $sheet->setArmeActuelle($this->bareHands)->setArmure($armor);

        $this->assertSame([], $this->rules->violations($sheet, ['armure' => 3]));
    }

    public function testExclusiveAdvantageOfAnotherClass(): void
    {
        $sheet = $this->sheet(40);
        $sheet->getPersonnage()->setClasse($this->entity(Classe::class, ['id' => 1, 'nom' => 'Bushi']));
        $advantage = $this->entity(Avantage::class, [
            'id' => 5,
            'nom' => 'Sensibilité',
            'cout' => 0,
            'exclusive' => $this->entity(Classe::class, ['id' => 2, 'nom' => 'Shugenja']),
        ]);
        $sheet->setAvantage1($advantage);

        $this->assertSame(['Sensibilité est réservé à la classe Shugenja.'], $this->rules->violations($sheet, []));
        $this->assertSame([], $this->rules->violations($sheet, ['avantage1' => 5]));
    }

    private function sheet(int $creationXp): FichePersonnage
    {
        $sheet = new FichePersonnage();
        $sheet->setCreationExp($creationXp);

        foreach (array_keys(Ring::TRAIT_LABELS) as $trait) {
            $sheet->{'set' . ucfirst($trait)}(2);
        }

        $character = $this->entity(Personnage::class, ['participations' => new ArrayCollection()]);
        $character->setFichePersonnage($sheet);

        return $sheet;
    }

    private function skill(string $name): Competence
    {
        return $this->entity(Competence::class, ['id' => 10, 'nom' => $name]);
    }

    private function object(int $id, string $name, string $category): Objet
    {
        return $this->entity(Objet::class, ['id' => $id, 'nom' => $name, 'categorie' => $category]);
    }

    private function entity(string $class, array $properties): object
    {
        $entity = new $class();

        foreach ($properties as $name => $value) {
            $property = new \ReflectionProperty($class, $name);
            $property->setAccessible(true);
            $property->setValue($entity, $value);
        }

        return $entity;
    }
}
