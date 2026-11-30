<?php

namespace App\Entity;

final class Ring
{
    public const LABELS = [
        'terre' => 'Terre',
        'air' => 'Air',
        'eau' => 'Eau',
        'feu' => 'Feu',
        'vide' => 'Vide',
    ];

    public const TRAITS = [
        'terre' => ['constitution', 'volonte'],
        'air' => ['reflexes', 'intuition'],
        'eau' => ['forceStat', 'perception'],
        'feu' => ['agilite', 'intelligence'],
    ];

    public const TRAIT_LABELS = [
        'constitution' => 'Constitution',
        'volonte' => 'Volonté',
        'reflexes' => 'Réflexes',
        'intuition' => 'Intuition',
        'agilite' => 'Agilité',
        'intelligence' => 'Intelligence',
        'forceStat' => 'Force',
        'perception' => 'Perception',
        'vide' => 'Vide',
    ];
}
