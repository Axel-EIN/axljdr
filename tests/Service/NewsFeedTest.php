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
use App\Tests\EntityFactoryTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;

class NewsFeedTest extends TestCase
{
    use EntityFactoryTrait;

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

    public function testLatestKeepsReadableElementsNewestFirstUpToTheLimit(): void
    {
        $public = $this->publishedCharacter(1, '2026-12-01');
        $readable = $this->publishedCharacter(2, '2026-12-03');
        $hidden = $this->publishedCharacter(3, '2026-12-05');
        $older = $this->publishedCharacter(4, '2026-11-01');

        $newsFeed = $this->newsFeed([[$public], [$readable, $hidden, $older]], [$hidden]);

        $this->assertSame([$readable, $public], $newsFeed->latest('character', 2));
    }

    public function testFreshPlayersComeBeforeReadableOthers(): void
    {
        $freshPlayer = $this->publishedCharacter(1, '2026-12-01');
        $stalePlayer = $this->publishedCharacter(2, '2026-12-02');
        $hiddenOther = $this->publishedCharacter(3, '2026-12-05');
        $readableOther = $this->publishedCharacter(4, '2026-12-04');
        $lastOther = $this->publishedCharacter(5, '2026-12-03');

        $newsFeed = $this->newsFeed(
            [[$freshPlayer, $stalePlayer], [], [$hiddenOther, $readableOther, $lastOther]],
            [$hiddenOther],
            [$freshPlayer]
        );

        $this->assertSame([$freshPlayer, $readableOther], $newsFeed->freshPlayersThenOthers(2));
    }

    public function testFeaturedChapterElementsComeFirstEvenWhenOlder(): void
    {
        $recent = $this->publishedCharacter(1, '2026-12-05');
        $featuredOld = $this->publishedCharacter(2, '2026-11-01');
        $featuredPublic = $this->publishedCharacter(3, '2026-12-01');

        $newsFeed = $this->newsFeed(
            [[$recent, $featuredPublic], [], [$featuredOld, $featuredPublic]],
            [],
            [],
            [$featuredOld, $featuredPublic]
        );

        $this->assertSame([$featuredPublic, $featuredOld], $newsFeed->latest('character', 2));
    }

    public function testFeaturedChapterOthersComeBeforeFreshPlayers(): void
    {
        $player = $this->publishedCharacter(1, '2026-12-05');
        $featuredOther = $this->publishedCharacter(2, '2026-11-01');

        $newsFeed = $this->newsFeed([[$player], [], [], [$featuredOther]], [], [$player], [$featuredOther]);

        $this->assertSame([$featuredOther, $player], $newsFeed->freshPlayersThenOthers(2));
    }

    private function newsFeed(array $results = [], array $hidden = [], array $fresh = [], array $featured = []): NewsFeed
    {
        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturnOnConsecutiveCalls(...$results);

        $queryBuilder = $this->createMock(QueryBuilder::class);
        foreach (['select', 'from', 'leftJoin', 'addSelect', 'andWhere', 'setParameter', 'orderBy', 'addOrderBy', 'setMaxResults'] as $method) {
            $queryBuilder->method($method)->willReturnSelf();
        }
        $queryBuilder->method('getQuery')->willReturn($query);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('createQueryBuilder')->willReturn($queryBuilder);

        $visibility = $this->createMock(Visibility::class);
        $visibility->method('readableOnly')->willReturnCallback(
            fn (array $elements) => array_values(array_filter($elements, fn ($element) => !in_array($element, $hidden, true)))
        );
        $visibility->method('isFresh')->willReturnCallback(fn ($element) => in_array($element, $fresh, true));

        return new NewsFeed(
            $entityManager,
            $this->createMock(CurrentPlayer::class),
            $visibility,
            $this->createMock(EpisodeRepository::class),
            $this->createMock(ParticipationRepository::class),
            $this->createMock(PersonnageRepository::class),
            $this->createMock(XpRanker::class),
            $this->currentChapter($featured)
        );
    }

    private function currentChapter(array $featured): CurrentChapter
    {
        $currentChapter = $this->createMock(CurrentChapter::class);
        $currentChapter->method('featuredIds')->willReturn(array_map(fn ($element) => $element->getId(), $featured));
        $currentChapter->method('isFeatured')->willReturnCallback(fn ($element) => in_array($element, $featured, true));

        return $currentChapter;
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

    private function publishedCharacter(int $id, string $publishedAt): Personnage
    {
        return $this->character($id)->setPublishedAt(new \DateTime($publishedAt));
    }
}
