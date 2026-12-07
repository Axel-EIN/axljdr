<?php

namespace App\Service;

use App\Entity\Lieu;
use App\Entity\Personnage;
use App\Entity\Status;
use App\Repository\ParticipationRepository;
use App\Repository\SceneRepository;

class AppearanceRanker
{
    private $participationRepository;
    private $sceneRepository;
    private $ranks;
    private $locationRanks;

    public function __construct(ParticipationRepository $participationRepository, SceneRepository $sceneRepository)
    {
        $this->participationRepository = $participationRepository;
        $this->sceneRepository = $sceneRepository;
    }

    public function sort(array $characters): array
    {
        $this->ranks ??= $this->participationRepository->findAppearanceRanks();

        usort($characters, function (Personnage $a, Personnage $b) {
            return [Status::SORT_ORDER[$a->getStatus()], $this->ranks[$a->getId()] ?? PHP_INT_MAX]
                <=> [Status::SORT_ORDER[$b->getStatus()], $this->ranks[$b->getId()] ?? PHP_INT_MAX];
        });

        return $characters;
    }

    public function sortLocations(array $locations): array
    {
        $this->locationRanks ??= $this->sceneRepository->findLocationAppearanceRanks();

        usort($locations, fn (Lieu $a, Lieu $b) => ($this->locationRanks[$a->getId()] ?? PHP_INT_MAX) <=> ($this->locationRanks[$b->getId()] ?? PHP_INT_MAX));

        return $locations;
    }
}
