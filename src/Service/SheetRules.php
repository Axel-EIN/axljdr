<?php

namespace App\Service;

use App\Entity\FichePersonnage;
use App\Entity\Objet;
use App\Entity\Ring;
use App\Repository\ObjetRepository;

class SheetRules
{
    public const MAX_RANK = 10;

    private const MAX_SCHOOL_SKILL = 2;

    private const ADVANTAGE_FIELDS = ['avantage1', 'avantage2', 'desavantage1', 'desavantage2'];

    private const EQUIPMENT = [
        'armeActuelle' => ['category' => 'ARME', 'label' => "L'arme"],
        'armure' => ['category' => 'ARMURE', 'label' => "L'armure"],
    ];

    private XpRanker $xpRanker;
    private ObjetRepository $objectRepository;

    public function __construct(XpRanker $xpRanker, ObjetRepository $objectRepository)
    {
        $this->xpRanker = $xpRanker;
        $this->objectRepository = $objectRepository;
    }

    public function snapshot(FichePersonnage $sheet): array
    {
        $ids = [];

        foreach (array_merge(self::ADVANTAGE_FIELDS, array_keys(self::EQUIPMENT)) as $field) {
            $ids[$field] = $sheet->{'get' . ucfirst($field)}()?->getId();
        }

        return $ids;
    }

    public function violations(FichePersonnage $sheet, array $before): array
    {
        return array_merge(
            $this->xpViolations($sheet),
            $this->traitViolations($sheet),
            $this->schoolViolations($sheet),
            $this->advantageViolations($sheet, $before),
            $this->equipmentViolations($sheet, $before)
        );
    }

    private function xpViolations(FichePersonnage $sheet): array
    {
        if ($this->xpRanker->remaining($sheet) >= 0) {
            return [];
        }

        return [sprintf(
            'Les XP dépensés (%d) dépassent les XP disponibles (%d).',
            $this->xpRanker->spent($sheet),
            $this->xpRanker->total($sheet->getPersonnage())
        )];
    }

    private function traitViolations(FichePersonnage $sheet): array
    {
        $violations = [];

        foreach (Ring::TRAIT_LABELS as $trait => $label) {
            $value = $sheet->{'get' . ucfirst($trait)}();

            if ($value < 1 || $value > self::MAX_RANK) {
                $violations[] = sprintf('Le trait %s doit être compris entre 1 et %d.', $label, self::MAX_RANK);
            }
        }

        return $violations;
    }

    private function schoolViolations(FichePersonnage $sheet): array
    {
        $violations = [];

        for ($i = 1; $i <= FichePersonnage::SKILL_SLOTS; $i++) {
            $skill = $sheet->{'getCompetence' . $i}();
            $offered = (int) $sheet->{'getCompEcole' . $i}();

            if ($skill !== null && ($offered < 0 || $offered > self::MAX_SCHOOL_SKILL)) {
                $violations[] = sprintf(
                    "La compétence %s reçoit %d rangs offerts par l'école : le maximum est %d.",
                    $skill->getNom(),
                    $offered,
                    self::MAX_SCHOOL_SKILL
                );
            }
        }

        return $violations;
    }

    private function advantageViolations(FichePersonnage $sheet, array $before): array
    {
        $class = $sheet->getPersonnage()->getClasse();
        $violations = [];

        foreach (self::ADVANTAGE_FIELDS as $field) {
            $advantage = $sheet->{'get' . ucfirst($field)}();
            $exclusive = $advantage?->getExclusive();

            if ($exclusive !== null && $exclusive->getId() !== $class?->getId() && $advantage->getId() !== ($before[$field] ?? null)) {
                $violations[] = sprintf('%s est réservé à la classe %s.', $advantage->getNom(), $exclusive->getNom());
            }
        }

        return $violations;
    }

    private function equipmentViolations(FichePersonnage $sheet, array $before): array
    {
        $violations = [];

        foreach (self::EQUIPMENT as $field => ['category' => $category, 'label' => $label]) {
            $object = $sheet->{'get' . ucfirst($field)}();

            if ($object !== null && !$this->isWearable($sheet, $object, $category) && $object->getId() !== ($before[$field] ?? null)) {
                $violations[] = sprintf("%s %s n'est pas dans l'inventaire.", $label, $object->getNom());
            }
        }

        return $violations;
    }

    private function isWearable(FichePersonnage $sheet, Objet $object, string $category): bool
    {
        if ($category === 'ARME' && $object === $this->objectRepository->findBareHands()) {
            return true;
        }

        return $object->getCategorie() === $category && $sheet->getInventoryItems()->contains($object);
    }
}
