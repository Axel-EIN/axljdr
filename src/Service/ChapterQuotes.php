<?php

namespace App\Service;

use App\Repository\ChapitreRepository;

class ChapterQuotes
{
    private const MIN_WORDS = 4;

    private $chapterRepository;

    public function __construct(ChapitreRepository $chapterRepository)
    {
        $this->chapterRepository = $chapterRepository;
    }

    public function all(): array
    {
        $citations = $this->chapterRepository->createQueryBuilder('chapter')
            ->select('chapter.citation')
            ->where('chapter.citation IS NOT NULL')
            ->orderBy('chapter.id')
            ->getQuery()
            ->getSingleColumnResult();

        $quotes = [];
        foreach ($citations as $citation) {
            $quote = $this->parse($citation);
            if ($quote !== null) {
                $quotes[] = $quote;
            }
        }

        return $quotes;
    }

    private function parse(string $citation): ?array
    {
        if (!preg_match('/«\s*(.+?)\s*»(.*)$/su', $citation, $matches)) {
            return null;
        }

        $lines = [];
        foreach (preg_split('/\R/u', $matches[1]) as $line) {
            $line = trim($line);
            if ($line !== '') {
                $lines = array_merge($lines, $this->splitLine($line));
            }
        }

        $author = trim(preg_replace('/^[\s—–-]+/u', '', $matches[2]));

        return ['lines' => $lines, 'author' => $author !== '' ? $author : null];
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
