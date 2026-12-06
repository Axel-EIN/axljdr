<?php

namespace App\Tests\Service;

use App\Service\RichText;
use PHPUnit\Framework\TestCase;

class RichTextTest extends TestCase
{
    public function testTableBecomesHeadAndBodyRows(): void
    {
        $text = "| ND | Difficulté |\n|---|---|\n| 5 | Très facile |\n| 10 | Facile |";

        $this->assertSame(
            '<span class="text-table">'
            . '<span class="text-table-row text-table-head"><span class="text-table-cell">ND</span> <span class="text-table-cell">Difficulté</span></span> '
            . '<span class="text-table-row"><span class="text-table-cell">5</span> <span class="text-table-cell">Très facile</span></span> '
            . '<span class="text-table-row"><span class="text-table-cell">10</span> <span class="text-table-cell">Facile</span></span>'
            . '</span>',
            (new RichText())->render($text)
        );
    }

    public function testTableCellsStaySeparatedWithoutTags(): void
    {
        $html = (new RichText())->render("| ND | Difficulté |\n|---|---|\n| 5 | Très facile |");

        $this->assertSame('ND Difficulté 5 Très facile', strip_tags($html));
    }

    public function testSeparatorAcceptsDashesAndColons(): void
    {
        $html = (new RichText())->render("| A | B |\n|—-|:–:|\n| 1 | 2 |");

        $this->assertStringContainsString('<span class="text-table">', $html);
        $this->assertStringNotContainsString('—', $html);
    }

    public function testPipesWithoutSeparatorStayText(): void
    {
        $this->assertSame("| A | B |<br />\n| 1 | 2 |", (new RichText())->render("| A | B |\n| 1 | 2 |"));
    }

    public function testTableKeepsSurroundingTextAndInlineMarkers(): void
    {
        $html = (new RichText())->render("Avant\n| A |\n|---|\n| **gras** |\nAprès");

        $this->assertSame(
            "Avant<br />\n"
            . '<span class="text-table">'
            . '<span class="text-table-row text-table-head"><span class="text-table-cell">A</span></span> '
            . '<span class="text-table-row"><span class="text-table-cell"><span class="bold">gras</span></span></span>'
            . '</span>Après',
            $html
        );
    }

    public function testInlineMarkersDoNotCrossCells(): void
    {
        $html = (new RichText())->render("| A | B |\n|---|---|\n| y | *voir |\n| z | note* |\n| **a | b** |");

        $this->assertStringNotContainsString('<em>', $html);
        $this->assertStringNotContainsString('<span class="bold">', $html);
        $this->assertStringContainsString('<span class="text-table-cell">*voir</span>', $html);
        $this->assertStringContainsString('<span class="text-table-cell">note*</span>', $html);
    }

    public function testTableRightAfterList(): void
    {
        $html = (new RichText())->render("- un\n| A |\n|---|\n| 1 |");

        $this->assertSame(
            '<span class="text-list"><span class="text-list-item">un</span></span>'
            . '<span class="text-table">'
            . '<span class="text-table-row text-table-head"><span class="text-table-cell">A</span></span> '
            . '<span class="text-table-row"><span class="text-table-cell">1</span></span>'
            . '</span>',
            $html
        );
    }

    public function testListRightAfterTable(): void
    {
        $html = (new RichText())->render("| A |\n|---|\n| 1 |\n- un");

        $this->assertSame(
            '<span class="text-table">'
            . '<span class="text-table-row text-table-head"><span class="text-table-cell">A</span></span> '
            . '<span class="text-table-row"><span class="text-table-cell">1</span></span>'
            . '</span>'
            . '<span class="text-list"><span class="text-list-item">un</span></span>',
            $html
        );
    }
}
