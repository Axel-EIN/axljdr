<?php

namespace App\Tests\Security;

use App\Entity\Utilisateur;
use App\Security\GameMasterVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class GameMasterVoterTest extends TestCase
{
    public function testGameMasterInPlayerModeKeepsBattleControls(): void
    {
        $user = (new Utilisateur())->setRoles(['ROLE_GM'])->setPlayerMode(true);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($user, GameMasterVoter::GAME_MASTER));
    }

    public function testAdminControlsTheBattle(): void
    {
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote((new Utilisateur())->setRoles(['ROLE_ADMIN']), GameMasterVoter::GAME_MASTER));
    }

    public function testPlayerAndVisitorDoNotControlTheBattle(): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote((new Utilisateur())->setRoles(['ROLE_PLAYER']), GameMasterVoter::GAME_MASTER));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(null, GameMasterVoter::GAME_MASTER));
    }

    public function testOtherAttributesAreIgnored(): void
    {
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote((new Utilisateur())->setRoles(['ROLE_GM']), 'ROLE_GM'));
    }

    private function vote(?Utilisateur $user, string $attribute): int
    {
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return (new GameMasterVoter())->vote($token, null, [$attribute]);
    }
}
