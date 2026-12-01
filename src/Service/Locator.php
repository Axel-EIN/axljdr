<?php
namespace App\Service;

use App\Entity\Episode;
use App\Entity\Lieu;
use App\Entity\Participation;
use App\Entity\Personnage;
use App\Entity\Scene;
use App\Repository\FichePersonnageRepository;
use App\Repository\LieuRepository;
use App\Repository\PersonnageRepository;
use App\Repository\ParticipationRepository;
use Doctrine\ORM\EntityManagerInterface;

class Locator
{
    private $participationRepository;
    private $sheetRepository;
    private $visibility;
    private $entityManager;
    private $locationRepository;
    private $characterRepository;
    private $journeys;
    private $wanderers;

    public function __construct(ParticipationRepository $participationRepository, FichePersonnageRepository $sheetRepository, Visibility $visibility, EntityManagerInterface $entityManager, LieuRepository $locationRepository, PersonnageRepository $characterRepository)
    {
        $this->participationRepository = $participationRepository;
        $this->sheetRepository = $sheetRepository;
        $this->visibility = $visibility;
        $this->entityManager = $entityManager;
        $this->locationRepository = $locationRepository;
        $this->characterRepository = $characterRepository;
    }

    public function positions(): array
    {
        $positions = [];
        foreach ($this->players() as $player) {
            if ($player['location'] !== null) {
                $positions[$player['location']->getId()][] = $player['character'];
            }
        }

        return $positions;
    }

    public function players(): array
    {
        $players = [];
        $wanderers = $this->wanderers();
        foreach ($this->journeys() as $id => $journey) {
            if (!isset($wanderers[$id])) {
                $spot = $journey['locations'][0]->getPlacedAncestor();
                $players[] = ['character' => $journey['character'], 'location' => $spot, 'locX' => $spot->getLocX(), 'locY' => $spot->getLocY()];
            }
        }

        foreach ($wanderers as $wanderer) {
            $players[] = ['character' => $wanderer['character'], 'location' => null, 'locX' => $wanderer['locX'], 'locY' => $wanderer['locY']];
        }

        return $players;
    }

    public function wanderers(): array
    {
        if ($this->wanderers !== null) {
            return $this->wanderers;
        }

        $this->wanderers = $this->listWanderers($this->sheetRepository->findPlacedForLivingPlayers());

        return $this->wanderers;
    }

    public function freePosition(?Personnage $character): ?array
    {
        if ($character === null) {
            return null;
        }

        $wanderers = $this->wanderers ?? $this->listWanderers($this->sheetRepository->findPlacedForLivingPlayers($character));

        return $wanderers[$character->getId()] ?? null;
    }

    public function trail(?Personnage $character, int $length = 6): array
    {
        if ($character === null) {
            return [];
        }

        $steps = array_map(function (Lieu $location) {
            $spot = $location->getPlacedAncestor();

            return ['locX' => $spot->getLocX(), 'locY' => $spot->getLocY()];
        }, $this->journeys()[$character->getId()]['locations'] ?? []);
        $free = $this->wanderers()[$character->getId()] ?? null;

        if ($free !== null) {
            array_unshift($steps, ['locX' => $free['locX'], 'locY' => $free['locY']]);
        }

        return array_slice($steps, 0, $length);
    }

    public function clearFreePositions(Scene $scene, ?array $characters = null): array
    {
        $location = $scene->getLieu();
        if ($location === null || $location->getPlacedAncestor() === null) {
            return [];
        }

        if ($characters === null) {
            $characters = array_map(function (Participation $participation) {
                return $participation->getPersonnage();
            }, $this->participationRepository->findBy(['scene' => $scene]));
        }

        $cleared = [];
        foreach ($characters as $character) {
            $sheet = $character->getFichePersonnage();
            if ($sheet === null || !$sheet->hasPositionLibre()) {
                continue;
            }

            $last = $this->participationRepository->findLastForCharacter($character);
            if ($last !== null && $last->getScene()->getId() === $scene->getId()) {
                $sheet->setLocX(null)->setLocY(null);
                $cleared[] = $character;
            }
        }

        if ($cleared !== []) {
            $this->entityManager->flush();
            $this->wanderers = null;
        }

        return $cleared;
    }

    public function position(?Personnage $character): ?Lieu
    {
        return $character === null ? null : $this->journeys()[$character->getId()]['locations'][0] ?? null;
    }

    public function map(?Personnage $character, bool $includeHiddenLocation = false): array
    {
        $freePosition = $this->freePosition($character);
        $currentPosition = $freePosition === null ? $this->position($character) : null;
        $currentSpot = $currentPosition?->getPlacedAncestor();
        $knownPosition = $currentPosition !== null && ($includeHiddenLocation || ($this->visibility->isListed($currentPosition) && $this->visibility->isListed($currentSpot)));
        $mapVisible = $freePosition !== null || $knownPosition;

        return [
            'free_position' => $freePosition,
            'current_position' => $currentPosition,
            'current_spot' => $currentSpot,
            'known_position' => $knownPosition,
            'map_visible' => $mapVisible,
            'locations' => $mapVisible ? $this->locationRepository->findAllSorted() : [],
        ];
    }

    private function listWanderers(array $sheets): array
    {
        $wanderers = [];
        foreach ($sheets as $sheet) {
            $character = $sheet->getPersonnage();

            if ($this->visibility->isListed($character) && $this->lastSceneReadable($character)) {
                $wanderers[$character->getId()] = [
                    'character' => $character,
                    'locX' => $sheet->getLocX(),
                    'locY' => $sheet->getLocY(),
                ];
            }
        }

        return $wanderers;
    }

    private function lastSceneReadable(Personnage $character): bool
    {
        $last = $this->participationRepository->findLastForCharacter($character);

        return $last === null || $this->visibility->isReadable($last->getScene()->getEpisodeParent());
    }

    private function journeys(): array
    {
        if ($this->journeys !== null) {
            return $this->journeys;
        }

        $this->journeys = [];
        $paths = $this->participationRepository->findPathsForLivingPlayers();
        $characters = $this->indexById($this->characterRepository->findWithSheet(array_column($paths, 'character')));
        $locations = $this->indexById($this->locationRepository->findBy(['id' => array_unique(array_column($paths, 'location'))]));
        $episodes = $this->indexById($this->entityManager->getRepository(Episode::class)->findBy(['id' => array_unique(array_column($paths, 'episode'))]));

        foreach ($paths as $path) {
            $character = $characters[$path['character']];
            $location = $locations[$path['location']];
            $spot = $location->getPlacedAncestor();

            if ($spot === null || !$this->visibility->isReadable($episodes[$path['episode']]) || !$this->visibility->isListed($character)) {
                continue;
            }

            $id = $character->getId();
            $visited = $this->journeys[$id]['locations'] ?? [];
            $last = end($visited);

            $this->journeys[$id]['character'] = $character;
            if ($last === false || $last->getPlacedAncestor()->getId() !== $spot->getId()) {
                $this->journeys[$id]['locations'][] = $location;
            }
        }

        return $this->journeys;
    }

    private function indexById(array $entities): array
    {
        $indexed = [];
        foreach ($entities as $entity) {
            $indexed[$entity->getId()] = $entity;
        }

        return $indexed;
    }
}
