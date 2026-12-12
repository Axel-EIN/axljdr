<?php

namespace App\Security;

use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class GameMasterVoter extends Voter
{
    public const GAME_MASTER = 'GAME_MASTER';

    protected function supports(string $attribute, $subject): bool
    {
        return $attribute === self::GAME_MASTER;
    }

    protected function voteOnAttribute(string $attribute, $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        return $user instanceof Utilisateur && array_intersect(PlayerModeVoter::GAME_MASTER_ROLES, $user->getRoles()) !== [];
    }
}
