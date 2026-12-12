<?php

namespace App\Service;

use App\Entity\Combatant;
use App\Entity\Competence;
use App\Entity\FichePersonnage;
use App\Entity\Personnage;

class CharacterStats
{
    public const DEFENSE_SKILL = 'Défense';
    public const BUSHI = 'Bushi';
    public const SECOND_ATTACK_RANK = 3;
    public const HEAVY_WEAPON = 'LOURDE';
    public const HEAVY_WEAPON_INITIATIVE = -5;
    public const DICE_QUICK_STATS = ['initiative', 'attack', 'damage'];
    public const QUICK_DEFAULTS = [
        'nd' => '20',
        'initiative' => '5g3',
        'attack' => '6g3',
        'damage' => '6g2',
        'reduction' => '0',
        'terre' => '3',
        'air' => '3',
        'reflexes' => '3',
        'defense' => '1',
        'vide' => '2',
    ];
    public const QUICK_STEPS = [
        'nd' => [5],
        'initiative' => ['1g0', '0g1'],
        'attack' => ['1g0', '0g1'],
        'damage' => ['1g0', '0g1'],
        'reduction' => [1],
        'terre' => [1],
        'air' => [1],
        'reflexes' => [1],
        'defense' => [1],
        'vide' => [1],
    ];
    private const UNARMED_DAMAGE = '0g1';

    private XpRanker $xpRanker;
    private SheetReader $reader;
    private \WeakMap $base;

    public function __construct(XpRanker $xpRanker, SheetReader $reader)
    {
        $this->xpRanker = $xpRanker;
        $this->reader = $reader;
        $this->base = new \WeakMap();
    }

    public function of(Combatant $combatant): array
    {
        $stats = $this->base[$combatant] ??= $combatant->hasSheet()
            ? $this->ofSheet($combatant->getPersonnage()->getFichePersonnage())
            : $this->ofQuickStats($combatant->getPersonnage(), $combatant->getQuickStats() ?? []);

        $stats['wounds'] = $combatant->getWounds();
        $stats['voidSpent'] = $combatant->getVoidSpent();
        $stats['woundLevel'] = FichePersonnage::woundLevelOf($stats['rings']['terre'], $stats['wounds']);

        return $stats;
    }

    public function ofSheet(FichePersonnage $sheet): array
    {
        $traits = $this->reader->traits($sheet);
        $reflexes = $traits['reflexes']['value'];
        $agility = $traits['agilite']['value'];
        $rank = $this->rank($sheet->getPersonnage());
        $armor = $sheet->getArmure();
        $weapon = $sheet->getArmeActuelle();
        [$attackRolled, $attackKept] = $this->reader->diceModifier($sheet->getAttaqueModifier());
        [$damageRolled, $damageKept] = $this->reader->diceModifier($sheet->getDmgModifier());
        [$weaponRolled, $weaponKept] = DiceRoller::parse($weapon !== null && $weapon->getVd() ? $weapon->getVd() : self::UNARMED_DAMAGE);
        $heavy = $weapon !== null && $weapon->getType() === self::HEAVY_WEAPON;
        $combatSkill = $sheet->getCompCombatActuelle();

        return $this->build($sheet->getPersonnage(), $rank, [
            'rings' => $this->reader->rings($traits),
            'reflexes' => $reflexes,
            'initiative' => [$reflexes + $rank, $reflexes, $this->reader->modifier($sheet->getInitiativeModifier()) + ($heavy ? self::HEAVY_WEAPON_INITIATIVE : 0)],
            'nd' => $this->reader->armorTn($sheet, $rank) + ($armor !== null ? (int) $armor->getNdArmure() : 0),
            'attack' => [
                $agility + $attackRolled + $this->skillRank($sheet, fn(Competence $skill) => $combatSkill !== null && $skill->getId() === $combatSkill->getId()),
                $agility + $attackKept,
            ],
            'damage' => [$weaponRolled + $traits['forceStat']['value'] + $damageRolled, $weaponKept + $damageKept],
            'reduction' => $this->reader->reduction($sheet),
            'defense' => $this->skillRank($sheet, fn(Competence $skill) => $skill->getNom() === self::DEFENSE_SKILL),
        ]);
    }

    public function ofQuickStats(Personnage $personnage, array $quick): array
    {
        $quick += self::QUICK_DEFAULTS;
        [$initiativeRolled, $initiativeKept] = DiceRoller::parse($quick['initiative']);

        return $this->build($personnage, $this->rank($personnage), [
            'rings' => [
                'terre' => (int) $quick['terre'],
                'air' => (int) $quick['air'],
                'eau' => 0,
                'feu' => 0,
                'vide' => (int) $quick['vide'],
            ],
            'reflexes' => (int) $quick['reflexes'],
            'initiative' => [$initiativeRolled, $initiativeKept, 0],
            'nd' => (int) $quick['nd'],
            'attack' => DiceRoller::parse($quick['attack']),
            'damage' => DiceRoller::parse($quick['damage']),
            'reduction' => (int) $quick['reduction'],
            'defense' => (int) $quick['defense'],
        ]);
    }

    public static function healthOf(?FichePersonnage $sheet): array
    {
        if ($sheet === null) {
            return ['maxHp' => null, 'hp' => null, 'woundLevel' => null];
        }

        $maxHp = FichePersonnage::knockOutWoundsOf($sheet->getTerre());

        return [
            'maxHp' => $maxHp,
            'hp' => max(0, $maxHp - $sheet->getWoundsTaken()),
            'woundLevel' => FichePersonnage::woundLevelOf($sheet->getTerre(), $sheet->getWoundsTaken()),
        ];
    }

    public function missingStatsMessage(Combatant $combatant): ?string
    {
        $errors = $this->errors($combatant);

        if (empty($errors)) {
            return null;
        }

        return sprintf('Statistiques rapides de %s à compléter : %s.', $combatant->getPersonnage()->getNomComplet(), implode(', ', $errors));
    }

    public function errors(Combatant $combatant): array
    {
        return $combatant->hasSheet() ? [] : $this->quickStatsErrors($combatant->getQuickStats());
    }

    public function quickStatsErrors(?array $quick): array
    {
        $errors = [];

        foreach (Combatant::QUICK_STATS as $key => $label) {
            $value = trim((string) ($quick[$key] ?? ''));

            if ($value === '') {
                continue;
            }

            $valid = in_array($key, self::DICE_QUICK_STATS, true)
                ? DiceRoller::isFormula($value)
                : preg_match('/^-?\d+$/', $value) === 1;

            if (!$valid) {
                $errors[] = $label;
            }
        }

        return $errors;
    }

    private function build(Personnage $personnage, int $rank, array $stats): array
    {
        $bushi = $personnage->getClasse() !== null && $personnage->getClasse()->getNom() === self::BUSHI;

        $stats['attacks'] = $bushi && $rank >= self::SECOND_ATTACK_RANK ? 2 : 1;
        $stats['maxWounds'] = FichePersonnage::knockOutWoundsOf($stats['rings']['terre']);

        return $stats;
    }

    private function skillRank(FichePersonnage $sheet, callable $match): int
    {
        for ($i = 1; $i <= FichePersonnage::SKILL_SLOTS; $i++) {
            $skill = $sheet->{'getCompetence' . $i}();

            if ($skill !== null && $match($skill)) {
                return (int) $sheet->{'getValeur' . $i}();
            }
        }

        return 0;
    }

    private function rank(Personnage $personnage): int
    {
        return $this->xpRanker->rank($this->xpRanker->total($personnage));
    }
}
