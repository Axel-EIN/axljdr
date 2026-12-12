<?php

namespace App\Tests\Security;

use App\Entity\Utilisateur;
use App\Security\GameMasterVoter;
use App\Security\PlayerModeVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\RoleVoter;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class PlayerModeVoterTest extends TestCase
{
    public function testGameMasterRoleIsDeniedInPlayerMode(): void
    {
        $user = (new Utilisateur())->setRoles(['ROLE_GM'])->setPlayerMode(true);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote($user, 'ROLE_GM'));
    }

    public function testGameMasterRoleIsGrantedInGameMasterMode(): void
    {
        $user = (new Utilisateur())->setRoles(['ROLE_GM']);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($user, 'ROLE_GM'));
    }

    public function testPlayerRoleIsKeptInPlayerMode(): void
    {
        $user = (new Utilisateur())->setRoles(['ROLE_GM', 'ROLE_PLAYER'])->setPlayerMode(true);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($user, 'ROLE_PLAYER'));
    }

    public function testGameMasterAttributeIsLeftToGameMasterVoter(): void
    {
        $user = (new Utilisateur())->setRoles(['ROLE_GM'])->setPlayerMode(true);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($user, GameMasterVoter::GAME_MASTER));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, (new GameMasterVoter())->vote($this->token($user), null, [GameMasterVoter::GAME_MASTER]));
    }

    private function vote(Utilisateur $user, string $attribute): int
    {
        return (new PlayerModeVoter(new RoleVoter()))->vote($this->token($user), null, [$attribute]);
    }

    private function token(Utilisateur $user): TokenInterface
    {
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $token->method('getRoleNames')->willReturn($user->getRoles());

        return $token;
    }
}
