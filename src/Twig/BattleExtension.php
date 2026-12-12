<?php

namespace App\Twig;

use App\Entity\FichePersonnage;
use App\Service\CharacterStats;
use App\Service\LiveBattles;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class BattleExtension extends AbstractExtension
{
    private const QUICK_TERRE_MAX = 20;

    private $liveBattles;

    public function __construct(LiveBattles $liveBattles)
    {
        $this->liveBattles = $liveBattles;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('live_battle', [$this->liveBattles, 'featured']),
            new TwigFunction('quick_hp_table', [$this, 'quickHpTable']),
            new TwigFunction('quick_hp', [$this, 'quickHp']),
        ];
    }

    public function quickHpTable(): array
    {
        return array_map([FichePersonnage::class, 'knockOutWoundsOf'], range(0, self::QUICK_TERRE_MAX));
    }

    public function quickHp($terre): int
    {
        $terre = trim((string) $terre);

        if (preg_match('/^\d+$/', $terre) !== 1) {
            $terre = CharacterStats::QUICK_DEFAULTS['terre'];
        }

        return FichePersonnage::knockOutWoundsOf((int) $terre);
    }
}
