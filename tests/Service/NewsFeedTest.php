<?php

namespace App\Tests\Service;

use App\Entity\Episode;
use App\Entity\Participation;
use App\Entity\Personnage;
use App\Entity\Scene;
use App\Repository\EpisodeRepository;
use App\Repository\ParticipationRepository;
use App\Repository\PersonnageRepository;
use App\Service\CurrentChapter;
use App\Service\CurrentPlayer;
use App\Service\NewsFeed;
use App\Service\Visibility;
use App\Service\XpRanker;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class NewsFeedTest extends TestCase
{
    public function testEpisodeCharactersStartWithTheLastMet(): void
    {
        $first = $this->character(1);
        $again = $this->character(2);
        $last = $this->character(3);
        $player = $this->character(4);

        $episode = (new Episode())
            ->addScene($this->scene([$first, $again]))
            ->addScene($this->scene([$again, $player], [$player]))
            ->addScene($this->scene([$last]));

        $this->assertSame([$last, $again, $first], $this->newsFeed()->episodeCharacters($episode));
    }

    private function newsFeed(): NewsFeed
    {
        return new NewsFeed(
            $this->createMock(EntityManagerInterface::class),
            $this->createMock(CurrentPlayer::class),
            $this->createMock(Visibility::class),
            $this->createMock(CurrentChapter::class),
            $this->createMock(EpisodeRepository::class),
            $this->createMock(ParticipationRepository::class),
            $this->createMock(PersonnageRepository::class),
            $this->createMock(XpRanker::class)
        );
    }

    private function scene(array $characters, array $players = []): Scene
    {
        $scene = new Scene();

        foreach ($characters as $character) {
            $scene->addParticipation((new Participation())
                ->setPersonnage($character)
                ->setEstPj(in_array($character, $players, true)));
        }

        return $scene;
    }

    private function character(int $id): Personnage
    {
        $character = new Personnage();
        (new \ReflectionProperty(Personnage::class, 'id'))->setValue($character, $id);

        return $character;
    }
}
