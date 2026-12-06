<?php

namespace App\Service;

class RichText
{
    private const HEADINGS = [
        1 => 'heading-articlepart',
        2 => 'heading-articlepart level-2',
        3 => 'heading-articlepart level-3',
    ];

    private const TABLE_BLOCK = '/((?:^[ \t]*\|.*\|[ \t\r]*(?:\R|$))+)/mu';

    private const TABLE_SEPARATOR = '/^[ \t]*\|(?:[ \t]*:?[-—–]+:?[ \t]*\|)+[ \t]*$/u';

    public function render(?string $text): string
    {
        $parts = preg_split(self::TABLE_BLOCK, (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE);

        return implode('', array_map(
            fn (string $part, int $index) => $index % 2 ? $this->table($part) : $this->blocks($part),
            $parts,
            array_keys($parts)
        ));
    }

    private function blocks(string $text): string
    {
        $text = preg_replace_callback(
            '/^[ \t]*(#{1,3})[ \t]+(.+?)[ \t\r]*$/mu',
            fn (array $heading) => '<span class="' . self::HEADINGS[strlen($heading[1])] . '">' . $heading[2] . '</span>',
            $text
        );

        $text = preg_replace_callback(
            '/(?:^[ \t]*-[ \t]+.*(?:\R|$))+/mu',
            fn (array $list) => '<span class="text-list">' . implode('', array_map(
                fn (string $item) => '<span class="text-list-item">' . preg_replace('/^[ \t]*-[ \t]+/u', '', $item) . '</span>',
                preg_split('/\R/u', rtrim($list[0], "\r\n"))
            )) . '</span>',
            $text
        );

        return nl2br($this->inline($text));
    }

    private function inline(string $text): string
    {
        $text = preg_replace_callback(
            '/\[([^\]\n]+)\]\(((?:https?:\/\/|\/(?![\/\\\\]))[^\s)"<>]*)\)/u',
            fn (array $link) => '<a href="' . $link[2] . '"' . (str_starts_with($link[2], '/') ? '' : ' target="_blank" rel="noopener"') . '>' . $link[1] . '</a>',
            $text
        );

        return preg_replace(
            [
                '/\*\*\*(?=\S)(.+?)(?<=\S)\*\*\*/u',
                '/\*\*(?=\S)(.+?)(?<=\S)\*\*/u',
                '/(?<![\w*])\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?![\w*])/u',
                '/==(?=\S)(.+?)(?<=\S)==/u',
            ],
            ['<span class="bold"><em>$1</em></span>', '<span class="bold">$1</span>', '<em>$1</em>', '<mark>$1</mark>'],
            $text
        );
    }

    private function table(string $block): string
    {
        $rows = preg_split('/\R/u', rtrim($block, "\r\n"));

        if (!preg_match(self::TABLE_SEPARATOR, $rows[1] ?? '')) {
            return $this->blocks($block);
        }

        $head = array_shift($rows);
        array_shift($rows);

        return '<span class="text-table">'
            . implode(' ', [$this->tableRow($head, true), ...array_map(fn (string $row) => $this->tableRow($row), $rows)])
            . '</span>';
    }

    private function tableRow(string $row, bool $head = false): string
    {
        return '<span class="text-table-row' . ($head ? ' text-table-head' : '') . '">' . implode(' ', array_map(
            fn (string $cell) => '<span class="text-table-cell">' . $this->inline(trim($cell)) . '</span>',
            explode('|', trim(trim($row), '|'))
        )) . '</span>';
    }
}
