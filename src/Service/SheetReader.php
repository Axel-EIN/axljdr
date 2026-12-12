<?php

namespace App\Service;

use App\Entity\Competence;
use App\Entity\FichePersonnage;
use App\Entity\Objet;
use App\Entity\Personnage;
use App\Entity\Ring;

class SheetReader
{
    public const GENDERS = ['M' => 'Homme', 'F' => 'Femme'];

    private const CATEGORY_ORDER = ['ARMURE' => 0, 'ARME' => 1, 'PROJECTILE' => 2, 'OBJET' => 3];
    private const QUALITY_ORDER = ['Mythique' => 0, 'Rare' => 1, 'Commun' => 2];

    public function traits(FichePersonnage $sheet): array
    {
        $traits = [];

        foreach (array_keys(Ring::TRAIT_LABELS) as $name) {
            $traits[$name] = ['value' => $sheet->attributEffectif($name), 'bonus' => $sheet->bonusAttribut($name)];
        }

        return $traits;
    }

    public function rings(array $traits): array
    {
        $rings = [];

        foreach (Ring::TRAITS as $ring => [$first, $second]) {
            $rings[$ring] = min($traits[$first]['value'], $traits[$second]['value']);
        }

        $rings['vide'] = $traits['vide']['value'];

        return $rings;
    }

    public function initiative(FichePersonnage $sheet, int $rank): string
    {
        $reflexes = $sheet->attributEffectif('reflexes');
        $initiative = ($reflexes + $rank) . 'g' . $reflexes;
        $modifier = $this->modifier($sheet->getInitiativeModifier());

        if ($modifier !== 0) {
            $initiative .= ($modifier > 0 ? '+' : '') . $modifier;
        }

        return $initiative;
    }

    public function armorTn(FichePersonnage $sheet, int $rank): int
    {
        return $sheet->attributEffectif('reflexes') * 5 + $rank + $this->modifier($sheet->getNdModifier());
    }

    public function reduction(FichePersonnage $sheet): int
    {
        $armor = $sheet->getArmure();

        return ($armor ? (int) $armor->getReduction() : 0) + $this->modifier($sheet->getReductionModifier());
    }

    public function modifier(?int $value): int
    {
        return max(FichePersonnage::MODIFIER_MIN, min(FichePersonnage::MODIFIER_MAX, (int) $value));
    }

    public function diceModifier(?string $formula): array
    {
        return array_map(fn (int $dice) => max(0, min(FichePersonnage::DICE_MODIFIER_MAX, $dice)), DiceRoller::parse($formula));
    }

    public function recovery(FichePersonnage $sheet, int $rank): int
    {
        return $sheet->attributEffectif('constitution') * 2 + $rank;
    }

    public function skills(FichePersonnage $sheet): array
    {
        $skills = [];

        for ($i = 1; $i <= FichePersonnage::SKILL_SLOTS; $i++) {
            $skill = $sheet->{'getCompetence' . $i}();

            if ($skill === null) {
                continue;
            }

            $skills[] = [
                'skill' => $skill,
                'value' => (int) $sheet->{'getValeur' . $i}(),
                'dojo' => (int) $sheet->{'getCompEcole' . $i}(),
                'specialisations' => $this->specialisations($skill, (string) $sheet->{'getSpecialisations' . $i}()),
                'tainted' => (bool) $skill->getDegradante(),
            ];
        }

        usort($skills, function (array $a, array $b) {
            return [$a['dojo'] > 0 ? 0 : 1, $this->sortable($a['skill']->getNom())]
                <=> [$b['dojo'] > 0 ? 0 : 1, $this->sortable($b['skill']->getNom())];
        });

        return $skills;
    }

    public function items(FichePersonnage $sheet): array
    {
        return $this->sortItems($sheet->getInventoryItems()->toArray());
    }

    public function sortItems(array $items): array
    {
        usort($items, fn (Objet $a, Objet $b) => $this->itemRank($a) <=> $this->itemRank($b));

        return $items;
    }

    private function itemRank(Objet $item): array
    {
        return [
            self::CATEGORY_ORDER[$item->getCategorie()] ?? count(self::CATEGORY_ORDER),
            self::QUALITY_ORDER[$item->getQuality()] ?? count(self::QUALITY_ORDER),
            $this->sortable($item->getNom()),
        ];
    }

    public function slug(Personnage $character): string
    {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $character->getNomComplet());
        $slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $ascii === false ? 'personnage' : $ascii) ?? '');

        return trim($slug, '-');
    }

    public function sortable(string $name): string
    {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $name);

        return strtolower($ascii === false ? $name : $ascii);
    }

    private function specialisations(Competence $skill, string $bitmask): array
    {
        $labels = [];

        for ($k = 1; $k <= 6; $k++) {
            $label = $skill->{'getSpecialisation' . $k}();

            if ($label && ($bitmask[$k - 1] ?? '0') === '1') {
                $labels[] = $label;
            }
        }

        return $labels;
    }
}
