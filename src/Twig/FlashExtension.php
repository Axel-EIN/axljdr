<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class FlashExtension extends AbstractExtension
{
    private const TYPES = [
        'success' => ['title' => 'Succès !', 'icon' => 'fa-check', 'role' => 'status'],
        'warning' => ['title' => 'Attention !', 'icon' => 'fa-exclamation', 'role' => 'alert'],
        'danger' => ['title' => 'Erreur !', 'icon' => 'fa-xmark', 'role' => 'alert'],
    ];

    public function getFunctions(): array
    {
        return [
            new TwigFunction('flash_types', [$this, 'types']),
        ];
    }

    public function types(): array
    {
        return self::TYPES;
    }
}
