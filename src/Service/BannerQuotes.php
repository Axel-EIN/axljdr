<?php

namespace App\Service;

use App\Entity\Clan;
use App\Entity\FactionType;
use App\Repository\ChapitreRepository;
use App\Repository\ClanRepository;
use App\Repository\ClasseRepository;
use App\Repository\PersonnageRepository;

class BannerQuotes
{
    private const MIN_WORDS = 4;

    private $chapterRepository;
    private $characterRepository;
    private $clanRepository;
    private $classRepository;
    private $visibility;

    public function __construct(ChapitreRepository $chapterRepository, PersonnageRepository $characterRepository, ClanRepository $clanRepository, ClasseRepository $classRepository, Visibility $visibility)
    {
        $this->chapterRepository = $chapterRepository;
        $this->characterRepository = $characterRepository;
        $this->clanRepository = $clanRepository;
        $this->classRepository = $classRepository;
        $this->visibility = $visibility;
    }

    public function all(): array
    {
        $quotes = [];
        foreach ($this->chapterRepository->findCitations() as $citation) {
            if (preg_match('/«\s*(.+?)\s*»(.*)$/su', $citation, $matches)) {
                $quotes[] = $this->quote($matches[1], preg_replace('/^[\s—–-]+/u', '', $matches[2]));
            }
        }

        foreach ($this->characterRepository->findCitations() as $character) {
            $quotes[] = $this->quote($character['citation'], $character['nom'] . ' ' . $character['prenom']);
        }

        foreach ($this->visibility->readableOnly($this->clanRepository->findWithCitation()) as $clan) {
            $quotes[] = $this->quote($clan->getCitation(), $this->clanAuthor($clan));
        }

        foreach ($this->classRepository->findCitations() as $class) {
            $quotes[] = $this->quote($class['citation'], 'Un ' . $class['nom']);
        }

        shuffle($quotes);

        return $quotes;
    }

    private function quote(string $text, string $author): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim($line);
            if ($line !== '') {
                $lines = array_merge($lines, $this->splitLine($line));
            }
        }

        $author = mb_strtoupper(trim($author));

        return ['lines' => $lines, 'author' => $author !== '' ? $author : null];
    }

    private function clanAuthor(Clan $clan): string
    {
        if (!in_array($clan->getType(), [FactionType::MAJEUR, FactionType::MINEUR], true)) {
            return $clan->getNom();
        }

        $article = ['F' => 'de la ', 'M' => 'du '][$clan->getGenre()] ?? '';
        if ($article !== '' && preg_match('/^[aeiouyhàâéèêëîïôûü]/iu', $clan->getNom())) {
            $article = "de l'";
        }

        return 'Le Clan ' . $article . $clan->getNom();
    }

    private function splitLine(string $line): array
    {
        [$separator, $mark] = str_contains($line, ' ; ') ? [' ; ', "\u{00A0};"] : [', ', ','];

        $pieces = [];
        foreach (explode($separator, $line) as $part) {
            $previous = count($pieces) - 1;
            if ($previous >= 0 && ($this->words($pieces[$previous]) < self::MIN_WORDS || $this->words($part) < self::MIN_WORDS)) {
                $pieces[$previous] .= $mark . ' ' . $part;
            } else {
                $pieces[] = $part;
            }
        }

        $last = array_pop($pieces);

        return [...array_map(fn ($piece) => $piece . $mark, $pieces), $last];
    }

    private function words(string $text): int
    {
        return count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY));
    }
}
