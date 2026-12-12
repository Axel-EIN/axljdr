<?php

namespace App\Tests\Twig;

use App\Entity\FichePersonnage;
use App\Service\CharacterStats;
use App\Service\LiveBattles;
use App\Twig\BattleExtension;
use PHPUnit\Framework\TestCase;

class BattleExtensionTest extends TestCase
{
    private BattleExtension $extension;

    protected function setUp(): void
    {
        $this->extension = new BattleExtension($this->createMock(LiveBattles::class));
    }

    public function testHpTableCoversEarthFromZeroToTwenty(): void
    {
        $table = $this->extension->quickHpTable();

        $this->assertCount(21, $table);
        $this->assertSame(FichePersonnage::knockOutWoundsOf(4), $table[4]);
    }

    public function testQuickHpFollowsAValidEarth(): void
    {
        $this->assertSame(FichePersonnage::knockOutWoundsOf(4), $this->extension->quickHp('4'));
        $this->assertSame(FichePersonnage::knockOutWoundsOf(4), $this->extension->quickHp(' 4 '));
    }

    public function testQuickHpFallsBackOnTheDefaultEarth(): void
    {
        $default = FichePersonnage::knockOutWoundsOf((int) CharacterStats::QUICK_DEFAULTS['terre']);

        $this->assertSame($default, $this->extension->quickHp('abc'));
        $this->assertSame($default, $this->extension->quickHp('-2'));
        $this->assertSame($default, $this->extension->quickHp(''));
    }
}
