<?php

namespace App\Tests\Service;

use App\Entity\Utilisateur;
use App\Service\CurrentPlayer;
use App\Tests\EntityFactoryTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Security;

class CurrentPlayerTest extends TestCase
{
    use EntityFactoryTrait;

    public function testGameMasterSeesAllOutsidePartyMode(): void
    {
        $player = $this->currentPlayer(true);

        $this->assertTrue($player->seesAll());
        $this->assertFalse($player->isParty());
        $this->assertNull($player->navigatingCharacter());
        $this->assertSame([], $player->perspectiveCharacters());
        $this->assertSame('self', $player->perspectiveKey());
    }

    public function testPlayerPerspectiveIsTheirMainCharacter(): void
    {
        $character = $this->character(7);
        $player = $this->currentPlayer(false, (new Utilisateur())->setMainCharacter($character));

        $this->assertFalse($player->seesAll());
        $this->assertSame($character, $player->navigatingCharacter());
        $this->assertSame([$character], $player->perspectiveCharacters());
    }

    public function testGameMasterDoesNotSeeAllInPartyMode(): void
    {
        $party = [$this->character(1), $this->character(2)];
        $player = $this->currentPlayer(true);

        $player->asParty($party, function () use ($player, $party) {
            $this->assertTrue($player->isParty());
            $this->assertFalse($player->seesAll());
            $this->assertNull($player->navigatingCharacter());
            $this->assertSame([], $player->characterIds());
            $this->assertSame($party, $player->perspectiveCharacters());
            $this->assertSame('party:1,2', $player->perspectiveKey());
        });

        $this->assertTrue($player->seesAll());
        $this->assertFalse($player->isParty());
    }

    public function testPartyModeHidesThePlayerCharacter(): void
    {
        $character = $this->character(7);
        $party = [$this->character(1)];
        $player = $this->currentPlayer(false, (new Utilisateur())->setMainCharacter($character));

        $player->asParty($party, function () use ($player, $party) {
            $this->assertNull($player->navigatingCharacter());
            $this->assertSame($party, $player->perspectiveCharacters());
        });

        $this->assertSame([$character], $player->perspectiveCharacters());
    }

    public function testAsPartyReturnsTheRenderResult(): void
    {
        $this->assertSame('frame', $this->currentPlayer(true)->asParty([], fn () => 'frame'));
    }

    public function testPartyModeIsRestoredAfterAnException(): void
    {
        $player = $this->currentPlayer(true);

        try {
            $player->asParty([$this->character(1)], function () {
                throw new \RuntimeException('render');
            });
            $this->fail('The exception must go through asParty.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('render', $exception->getMessage());
        }

        $this->assertFalse($player->isParty());
        $this->assertTrue($player->seesAll());
    }

    private function currentPlayer(bool $gameMaster, ?Utilisateur $user = null): CurrentPlayer
    {
        $security = $this->createMock(Security::class);
        $security->method('isGranted')->willReturn($gameMaster);
        $security->method('getUser')->willReturn($user);

        return new CurrentPlayer($security);
    }
}
