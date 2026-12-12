<?php

namespace App\Service;

use App\Entity\Battle;
use App\Repository\BattleRepository;
use App\Repository\PlayStateRepository;
use App\Security\GameMasterVoter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Security;

class LiveBattles
{
    private $battleRepository;
    private $currentPlayer;
    private $security;
    private $playStateRepository;
    private $urlGenerator;
    private $featured = false;

    public function __construct(BattleRepository $battleRepository, CurrentPlayer $currentPlayer, Security $security, PlayStateRepository $playStateRepository, UrlGeneratorInterface $urlGenerator)
    {
        $this->battleRepository = $battleRepository;
        $this->currentPlayer = $currentPlayer;
        $this->security = $security;
        $this->playStateRepository = $playStateRepository;
        $this->urlGenerator = $urlGenerator;
    }

    public function featured(): ?array
    {
        if ($this->featured !== false) {
            return $this->featured;
        }

        $mine = $this->battleRepository->findLiveFor($this->currentPlayer->characterIds());

        if (!empty($mine)) {
            return $this->featured = $this->entry($mine[0], true);
        }

        $live = $this->battleRepository->findLive();

        return $this->featured = empty($live) ? null : $this->entry($live[0], $this->security->isGranted(GameMasterVoter::GAME_MASTER));
    }

    private function entry(Battle $battle, bool $participant): array
    {
        return [
            'battle' => $battle,
            'participant' => $participant,
            'label' => $participant ? 'Rejoindre' : 'Regarder',
            'url' => $battle->getId() === $this->playStateRepository->shownBattleId()
                ? $this->urlGenerator->generate('play')
                : $this->urlGenerator->generate('battle', ['id' => $battle->getId()]),
        ];
    }
}
