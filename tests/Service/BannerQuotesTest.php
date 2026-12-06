<?php

namespace App\Tests\Service;

use App\Entity\Clan;
use App\Entity\FactionType;
use App\Repository\ChapitreRepository;
use App\Repository\ClanRepository;
use App\Repository\ClasseRepository;
use App\Repository\PersonnageRepository;
use App\Service\BannerQuotes;
use App\Service\Visibility;
use PHPUnit\Framework\TestCase;

class BannerQuotesTest extends TestCase
{
    public function testMajorAndMinorClansAreAuthoredAsTheClan(): void
    {
        $clans = [
            $this->clan('Grue', 'F', FactionType::MAJEUR),
            $this->clan('Lion', 'M', FactionType::MAJEUR),
            $this->clan('Araignée', 'F', FactionType::MINEUR),
        ];

        $this->assertEqualsCanonicalizing(
            ['LE CLAN DE LA GRUE', 'LE CLAN DU LION', "LE CLAN DE L'ARAIGNÉE"],
            $this->authors($clans)
        );
    }

    public function testOtherFactionsKeepTheirName(): void
    {
        $clans = [$this->clan('Confrérie de Shinsei', 'F', FactionType::NON_ALIGNE)];

        $this->assertSame(['CONFRÉRIE DE SHINSEI'], $this->authors($clans));
    }

    public function testClassesAreAuthoredAsOneOfThem(): void
    {
        $classes = [['nom' => 'Bushi', 'citation' => 'Mon sabre est mon âme.']];

        $this->assertSame(['UN BUSHI'], $this->authors([], $classes));
    }

    private function authors(array $clans, array $classes = []): array
    {
        $chapterRepository = $this->createMock(ChapitreRepository::class);
        $chapterRepository->method('findCitations')->willReturn([]);

        $characterRepository = $this->createMock(PersonnageRepository::class);
        $characterRepository->method('findCitations')->willReturn([]);

        $clanRepository = $this->createMock(ClanRepository::class);
        $clanRepository->method('findWithCitation')->willReturn($clans);

        $classRepository = $this->createMock(ClasseRepository::class);
        $classRepository->method('findCitations')->willReturn($classes);

        $visibility = $this->createMock(Visibility::class);
        $visibility->method('readableOnly')->willReturnArgument(0);

        $quotes = (new BannerQuotes($chapterRepository, $characterRepository, $clanRepository, $classRepository, $visibility))->all();

        return array_column($quotes, 'author');
    }

    private function clan(string $name, string $gender, int $type): Clan
    {
        return (new Clan())
            ->setNom($name)
            ->setGenre($gender)
            ->setType($type)
            ->setCitation('La voie du guerrier est sans fin.');
    }
}
