<?php

namespace App\Form;

use App\Entity\FichePersonnage;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

final class SheetModifierFields
{
    private const LABELS = [
        'reductionModifier' => 'Modificateur de réduction',
        'ndModifier' => 'Modificateur de ND pour être touché',
        'initiativeModifier' => "Modificateur d'initiative",
        'attaqueModifier' => "Modificateur d'attaque",
        'dmgModifier' => 'Modificateur de dégâts',
    ];

    private const DICE = ['attaqueModifier', 'dmgModifier'];

    public static function add(FormBuilderInterface $builder, bool $withHints): void
    {
        foreach (self::LABELS as $name => $label) {
            $dice = in_array($name, self::DICE, true);
            $options = ['required' => false, 'label' => $label];

            if (!$dice) {
                $options['invalid_message'] = 'Le modificateur doit être un nombre entier.';
            }

            if ($withHints) {
                $options = $dice ? self::diceHints($options) : self::integerHints($options);
            }

            $builder->add($name, $dice ? TextType::class : IntegerType::class, $options);
        }
    }

    private static function integerHints(array $options): array
    {
        return $options + [
            'help' => sprintf('De %d à %d.', FichePersonnage::MODIFIER_MIN, FichePersonnage::MODIFIER_MAX),
            'attr' => ['min' => FichePersonnage::MODIFIER_MIN, 'max' => FichePersonnage::MODIFIER_MAX],
        ];
    }

    private static function diceHints(array $options): array
    {
        return [
            'label' => $options['label'] . ' (XgY)',
            'help' => sprintf('De 0g0 à %1$dg%1$d.', FichePersonnage::DICE_MODIFIER_MAX),
            'attr' => [
                'placeholder' => 'ex : 1g0',
                'pattern' => FichePersonnage::DICE_MODIFIER_PATTERN,
            ],
        ] + $options;
    }
}
