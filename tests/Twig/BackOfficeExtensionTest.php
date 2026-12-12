<?php

namespace App\Tests\Twig;

use App\Entity\Development;
use App\Entity\FichePersonnage;
use App\Entity\Participation;
use App\Entity\Personnage;
use App\Entity\Saison;
use App\Tests\EntityFactoryTrait;
use App\Twig\BackOfficeExtension;
use PHPUnit\Framework\TestCase;

class BackOfficeExtensionTest extends TestCase
{
    use EntityFactoryTrait;

    private BackOfficeExtension $extension;

    protected function setUp(): void
    {
        $this->extension = new BackOfficeExtension();
    }

    public function testCharacterNameIsTheFullName(): void
    {
        $this->assertSame('Kakita Ryoku', $this->extension->elementName($this->namedCharacter()));
    }

    public function testNameSkipsEmptyAttributes(): void
    {
        $season = (new Saison())->setTitre('Le Vent du Nord');

        $this->assertSame('Le Vent du Nord', $this->extension->elementName($season));
    }

    public function testSheetAndDevelopmentTakeTheirCharacterName(): void
    {
        $character = $this->namedCharacter();

        $this->assertSame('Kakita Ryoku', $this->extension->elementName($this->entity(FichePersonnage::class, ['personnage' => $character])));
        $this->assertSame('Kakita Ryoku', $this->extension->elementName($this->entity(Development::class, ['participation' => (new Participation())->setPersonnage($character)])));
    }

    public function testNoElementHasNoName(): void
    {
        $this->assertNull($this->extension->elementName(null));
        $this->assertNull($this->extension->elementName(new FichePersonnage()));
    }

    public function testDefiniteLabelElidesBeforeVowelOrH(): void
    {
        $this->assertSame("l'Épisode", $this->extension->labelDefinite('Épisode', 'un'));
        $this->assertSame("l'Archive", $this->extension->labelDefinite('Archive', 'une'));
        $this->assertSame('la Scène de jeu', $this->extension->labelDefinite('Scène de jeu', 'une'));
        $this->assertSame('le Personnage', $this->extension->labelDefinite('Personnage', 'un'));
    }

    public function testPartitiveLabelIsLowerCase(): void
    {
        $this->assertSame("d'épisodes", $this->extension->labelPartitive('Épisodes'));
        $this->assertSame('de personnages', $this->extension->labelPartitive('Personnages'));
    }

    private function namedCharacter(): Personnage
    {
        return (new Personnage())->setNom('Kakita')->setPrenom('Ryoku');
    }
}
