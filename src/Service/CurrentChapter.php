<?php

namespace App\Service;

use App\Entity\Chapitre;
use App\Entity\Episode;
use App\Entity\Scene;
use App\Repository\ChapitreRepository;
use App\Repository\EpisodeRepository;
use Doctrine\ORM\EntityManagerInterface;

class CurrentChapter
{
    private const SOURCES = [
        'character' => ['join' => 's.participations', 'id' => 'IDENTITY(element.personnage)'],
        'location' => ['join' => null, 'id' => 'IDENTITY(s.lieu)'],
        'object' => ['join' => 's.foundObjects', 'id' => 'element.id'],
    ];

    private $entityManager;
    private $episodeRepository;
    private $chapitreRepository;
    private $lastEpisode = false;
    private $featured = false;
    private $chapterIds;
    private $elementIds = [];

    public function __construct(
        EntityManagerInterface $entityManager,
        EpisodeRepository $episodeRepository,
        ChapitreRepository $chapitreRepository
    ) {
        $this->entityManager = $entityManager;
        $this->episodeRepository = $episodeRepository;
        $this->chapitreRepository = $chapitreRepository;
    }

    public function lastEpisode(): ?Episode
    {
        if ($this->lastEpisode === false) {
            $this->lastEpisode = $this->episodeRepository->findLastPublished(1, false, $this->featured())[0] ?? null;
        }

        return $this->lastEpisode;
    }

    public function featured(): ?Chapitre
    {
        if ($this->featured === false) {
            $this->featured = $this->chapitreRepository->findOneBy(['featured' => true]);
        }

        return $this->featured;
    }

    public function isFeatured($element): bool
    {
        return $this->featured() !== null && $this->isRevealed($element);
    }

    public function featuredIds(string $key): array
    {
        return $this->featured() === null ? [] : array_keys($this->elementIds($key));
    }

    public function isRevealed($element): bool
    {
        $key = EntityRegistry::keyOf($element);

        return $key !== null && isset($this->elementIds($key)[$element->getId()]);
    }

    private function chapterIds(): array
    {
        if ($this->chapterIds === null) {
            $featured = $this->featured();
            $this->chapterIds = $featured === null ? $this->chapitreRepository->findOpenIds() : [$featured->getId()];
        }

        return $this->chapterIds;
    }

    private function elementIds(string $key): array
    {
        if (!isset($this->elementIds[$key])) {
            $this->elementIds[$key] = $this->findElementIds($key);
        }

        return $this->elementIds[$key];
    }

    private function findElementIds(string $key): array
    {
        $chapterIds = $this->chapterIds();
        $source = self::SOURCES[$key] ?? null;

        if ($chapterIds === [] || $source === null) {
            return [];
        }

        $qb = $this->entityManager->createQueryBuilder()
            ->select('DISTINCT ' . $source['id'] . ' AS id')
            ->from(Scene::class, 's')
            ->join('s.episodeParent', 'e')
            ->andWhere('e.chapitreParent IN (:chapterIds)')
            ->setParameter('chapterIds', $chapterIds);
        EpisodeRepository::onlyPublished($qb, 'e');

        if ($source['join'] !== null) {
            $qb->join($source['join'], 'element');
        }

        return array_fill_keys(array_filter(array_column($qb->getQuery()->getScalarResult(), 'id')), true);
    }
}
