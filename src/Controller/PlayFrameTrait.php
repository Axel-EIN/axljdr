<?php

namespace App\Controller;

use App\Entity\Personnage;
use App\Repository\LieuRepository;
use App\Service\ScenePlayer;

trait PlayFrameTrait
{
    private function renderPlayFrame(ScenePlayer $scenePlayer, LieuRepository $locationRepository, ?Personnage $self = null): string
    {
        return $scenePlayer->asParty(function () use ($scenePlayer, $locationRepository, $self) {
            $frame = $scenePlayer->frame();

            return $this->renderView('play/_frame.html.twig', $frame + [
                'locations' => $frame['spot'] === null ? [] : $locationRepository->findAllSorted(),
                'self' => $self === null ? null : $self->getId(),
            ]);
        });
    }
}
