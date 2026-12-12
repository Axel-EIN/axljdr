<?php

namespace App\Service;

use App\Entity\Personnage;
use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Security;

class CurrentPlayer
{
    private const SELF = 'self';

    private const PARTY = 'party';

    private $security;
    private $party;

    public function __construct(Security $security)
    {
        $this->security = $security;
    }

    public function asParty(array $party, callable $render): mixed
    {
        $previous = $this->party;
        $this->party = array_values($party);

        try {
            return $render();
        } finally {
            $this->party = $previous;
        }
    }

    public function isParty(): bool
    {
        return $this->party !== null;
    }

    public function perspectiveCharacters(): array
    {
        if ($this->isParty()) {
            return $this->party;
        }

        $character = $this->navigatingCharacter();

        return $character === null ? [] : [$character];
    }

    public function perspectiveKey(): string
    {
        if (!$this->isParty()) {
            return self::SELF;
        }

        return self::PARTY . ':' . implode(',', array_map(fn (Personnage $character) => $character->getId(), $this->party));
    }

    public function navigatingCharacter(): ?Personnage
    {
        return $this->isParty() || $this->seesAll() ? null : $this->mainCharacter();
    }

    public function mainCharacter(): ?Personnage
    {
        $user = $this->security->getUser();

        if (!$user instanceof Utilisateur) {
            return null;
        }

        if ($user->getMainCharacter() !== null) {
            return $user->getMainCharacter();
        }

        $latest = null;
        foreach ($user->getPersonnages() as $character) {
            if ($latest === null || $character->getId() > $latest->getId()) {
                $latest = $character;
            }
        }

        return $latest;
    }

    public function seesAll(): bool
    {
        return !$this->isParty() && $this->security->isGranted('ROLE_GM');
    }

    public function characterIds(): array
    {
        $character = $this->navigatingCharacter();

        return $character === null ? [] : [$character->getId()];
    }
}
