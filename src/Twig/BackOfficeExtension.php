<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class BackOfficeExtension extends AbstractExtension
{
    private const NAME_GETTERS = ['getNomComplet', 'getNom', 'getTitre', 'getTitle', 'getLabel', 'getPseudo'];

    private const ELIDED = '/^[aeiouyéèêh]/iu';

    public function getFunctions(): array
    {
        return [
            new TwigFunction('element_name', [$this, 'elementName']),
            new TwigFunction('label_definite', [$this, 'labelDefinite']),
            new TwigFunction('label_partitive', [$this, 'labelPartitive']),
        ];
    }

    public function elementName(?object $element): ?string
    {
        if ($element === null) {
            return null;
        }

        foreach (self::NAME_GETTERS as $getter) {
            $name = method_exists($element, $getter) ? $element->$getter() : null;
            if (is_string($name) && trim($name) !== '') {
                return $name;
            }
        }

        return method_exists($element, 'getPersonnage') ? $this->elementName($element->getPersonnage()) : null;
    }

    public function labelDefinite(string $label, string $article = 'un'): string
    {
        if ($this->isElided($label)) {
            return "l'" . $label;
        }

        return ($article === 'une' ? 'la ' : 'le ') . $label;
    }

    public function labelPartitive(string $labels): string
    {
        $labels = mb_strtolower($labels);

        return ($this->isElided($labels) ? "d'" : 'de ') . $labels;
    }

    private function isElided(string $word): bool
    {
        return preg_match(self::ELIDED, $word) === 1;
    }
}
