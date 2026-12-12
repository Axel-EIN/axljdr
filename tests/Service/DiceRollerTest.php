<?php

namespace App\Tests\Service;

use App\Service\DiceRoller;
use PHPUnit\Framework\TestCase;

class DiceRollerTest extends TestCase
{
    public function testKeepsHighestDice(): void
    {
        $roll = $this->roller([3, 8, 5])->roll(3, 2, 1);

        $this->assertSame([3, 8, 5], $roll['dice']);
        $this->assertSame([8, 5], $roll['kept']);
        $this->assertSame(14, $roll['total']);
        $this->assertSame('3g2+1', $roll['formula']);
    }

    public function testTensExplode(): void
    {
        $roll = $this->roller([10, 4, 2])->roll(2, 1);

        $this->assertSame([14, 2], $roll['dice']);
        $this->assertSame(14, $roll['total']);
    }

    public function testDiceAboveTenGiveTwoPointsEach(): void
    {
        $roll = $this->roller(array_fill(0, 10, 1))->roll(13, 4);

        $this->assertCount(10, $roll['dice']);
        $this->assertSame(6, $roll['bonus']);
        $this->assertSame(10, $roll['total']);
        $this->assertSame('10g4+6', $roll['formula']);
    }

    public function testKeptDiceAreCappedAtTen(): void
    {
        $roll = $this->roller(array_fill(0, 10, 2))->roll(12, 11);

        $this->assertCount(10, $roll['kept']);
        $this->assertSame(24, $roll['total']);
    }

    public function testParse(): void
    {
        $this->assertSame([7, 3], DiceRoller::parse('7g3'));
        $this->assertSame([0, 0], DiceRoller::parse(null));
        $this->assertSame([0, 0], DiceRoller::parse('n/a'));
    }

    public function testIsFormula(): void
    {
        $this->assertTrue(DiceRoller::isFormula(' 5g3 '));
        $this->assertFalse(DiceRoller::isFormula('5'));
        $this->assertFalse(DiceRoller::isFormula(null));
    }

    private function roller(array $faces): DiceRoller
    {
        return new DiceRoller(function () use (&$faces) {
            return array_shift($faces);
        });
    }
}
