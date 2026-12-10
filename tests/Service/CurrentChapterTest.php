<?php

namespace App\Tests\Service;

use App\Entity\Chapitre;
use App\Entity\Lieu;
use App\Repository\ChapitreRepository;
use App\Repository\EpisodeRepository;
use App\Service\CurrentChapter;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;

class CurrentChapterTest extends TestCase
{
    public function testFeaturedChapterIsTheOnlyCurrentChapter(): void
    {
        $chapterIds = null;
        $currentChapter = $this->currentChapter($this->chapter(7), [3, 5], [['id' => 4]], $chapterIds);

        $this->assertTrue($currentChapter->isFeatured($this->location(4)));
        $this->assertFalse($currentChapter->isFeatured($this->location(9)));
        $this->assertSame([4], $currentChapter->featuredIds('location'));
        $this->assertSame([7], $chapterIds);
    }

    public function testOpenChaptersAreCurrentWithoutFeaturedChapter(): void
    {
        $chapterIds = null;
        $currentChapter = $this->currentChapter(null, [3, 5], [['id' => 4]], $chapterIds);

        $this->assertTrue($currentChapter->isRevealed($this->location(4)));
        $this->assertFalse($currentChapter->isFeatured($this->location(4)));
        $this->assertSame([], $currentChapter->featuredIds('location'));
        $this->assertSame([3, 5], $chapterIds);
    }

    private function currentChapter(?Chapitre $featured, array $openIds, array $rows, ?array &$chapterIds): CurrentChapter
    {
        $query = $this->createMock(Query::class);
        $query->method('getScalarResult')->willReturn($rows);

        $queryBuilder = $this->createMock(QueryBuilder::class);
        foreach (['select', 'from', 'join', 'andWhere'] as $method) {
            $queryBuilder->method($method)->willReturnSelf();
        }
        $queryBuilder->method('setParameter')->willReturnCallback(function ($name, $value) use ($queryBuilder, &$chapterIds) {
            if ($name === 'chapterIds') {
                $chapterIds = $value;
            }

            return $queryBuilder;
        });
        $queryBuilder->method('getQuery')->willReturn($query);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('createQueryBuilder')->willReturn($queryBuilder);

        $chapterRepository = $this->createMock(ChapitreRepository::class);
        $chapterRepository->method('findOneBy')->willReturn($featured);
        $chapterRepository->method('findOpenIds')->willReturn($openIds);

        return new CurrentChapter($entityManager, $this->createMock(EpisodeRepository::class), $chapterRepository);
    }

    private function chapter(int $id): Chapitre
    {
        $chapter = (new Chapitre())->setFeatured(true);
        (new \ReflectionProperty(Chapitre::class, 'id'))->setValue($chapter, $id);

        return $chapter;
    }

    private function location(int $id): Lieu
    {
        $location = new Lieu();
        (new \ReflectionProperty(Lieu::class, 'id'))->setValue($location, $id);

        return $location;
    }
}
