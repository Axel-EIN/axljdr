<?php

namespace App\Service;

class DiceRoller
{
    public const MAX_DICE = 10;
    public const EXCESS_DIE_BONUS = 2;

    private const FORMULA = '/^\s*(-?\d+)\s*g\s*(-?\d+)\s*$/i';

    private $random;

    public function __construct(?callable $random = null)
    {
        $this->random = $random ?? function (): int {
            return random_int(1, 10);
        };
    }

    public function roll(int $rolled, int $kept, int $bonus = 0): array
    {
        $rolled = max(0, $rolled);
        $bonus += max(0, $rolled - self::MAX_DICE) * self::EXCESS_DIE_BONUS;
        $rolled = min($rolled, self::MAX_DICE);
        $kept = max(0, min($kept, $rolled));
        $dice = [];

        for ($i = 0; $i < $rolled; $i++) {
            $dice[] = $this->explodingDie();
        }

        $sorted = $dice;
        rsort($sorted);
        $keptDice = array_slice($sorted, 0, $kept);

        return [
            'formula' => self::formula($rolled, $kept, $bonus),
            'dice' => $dice,
            'kept' => $keptDice,
            'bonus' => $bonus,
            'total' => array_sum($keptDice) + $bonus,
            'manual' => false,
        ];
    }

    public function manual(int $total): array
    {
        return [
            'formula' => null,
            'dice' => [],
            'kept' => [],
            'bonus' => 0,
            'total' => $total,
            'manual' => true,
        ];
    }

    public static function isFormula(?string $formula): bool
    {
        return $formula !== null && preg_match(self::FORMULA, $formula) === 1;
    }

    public static function parse(?string $formula): array
    {
        if ($formula === null || !preg_match(self::FORMULA, $formula, $parts)) {
            return [0, 0];
        }

        return [(int) $parts[1], (int) $parts[2]];
    }

    public static function formula(int $rolled, int $kept, int $bonus = 0): string
    {
        return $rolled . 'g' . $kept . ($bonus !== 0 ? ($bonus > 0 ? '+' : '') . $bonus : '');
    }

    private function explodingDie(): int
    {
        $total = 0;

        do {
            $face = ($this->random)();
            $total += $face;
        } while ($face === 10);

        return $total;
    }
}
