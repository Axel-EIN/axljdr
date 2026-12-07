<?php

namespace App\Controller;

use App\Entity\Clan;
use App\Entity\FactionType;
use App\Entity\Lieu;
use App\Entity\Lore;
use App\Entity\Archive;
use App\Repository\ClanRepository;
use App\Repository\LieuRepository;
use App\Repository\LoreRepository;
use App\Repository\ArchiveRepository;
use App\Repository\SaisonRepository;
use App\Service\HistoryRanker;
use App\Service\AppearanceRanker;
use App\Service\LocationGrouper;
use App\Service\Exploration;
use App\Service\Visibility;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

class WorldController extends AbstractController
{
  use VisibilityTrait;

  /**
   * @Route("/world", name="world")
   */
  public function index(ClanRepository $clanRepository,
                        ArchiveRepository $archiveRepository,
                        LieuRepository $locationRepository,
                        LoreRepository $loreRepository,
                        Visibility $visibility,
                        LocationGrouper $locationGrouper,
                        AppearanceRanker $appearanceRanker): Response
  {
    $factions = array_fill_keys(array_keys(FactionType::GROUPS), []);
    foreach ($clanRepository->findAllSorted() as $clan) {
      if ($visibility->isListed($clan)) {
        $factions[$clan->getType()][] = $clan;
      }
    }
    $archives = $archiveRepository->findall();
    $locationGroups = $locationGrouper->byFaction($appearanceRanker->sortLocations($locationRepository->findAllSorted()));
    $lores = $loreRepository->findall();

    $sections = [];
    $i = 0;
    $sections[$i]['entity'] = 'lore';
    $sections[$i]['label_one'] = "un Lore";
    $sections[$i]['titleLight'] = 'Le ';
    $sections[$i]['titleStrong'] = 'Lore';

    $i++;
    $sections[$i]['entity'] = 'clan';
    $sections[$i]['label_one'] = "une faction";
    $sections[$i]['titleLight'] = 'Les ';
    $sections[$i]['titleStrong'] = 'Factions';

    $i++;
    $sections[$i]['entity'] = 'archive';
    $sections[$i]['label_one'] = "une archive";
    $sections[$i]['titleLight'] = 'Les ';
    $sections[$i]['titleStrong'] = 'Archives';

    $i++;
    $sections[$i]['entity'] = 'location';
    $sections[$i]['label_one'] = "un lieu";
    $sections[$i]['titleLight'] = 'Les ';
    $sections[$i]['titleStrong'] = 'Lieux';

    $header_classname = 'world';
    $header_up = "Univers du Jeu";
    $header_down = "L'Empire d'Émeraude";
    $category = 'world';

    return $this->render('world/index.html.twig', [
      'factions' => $factions,
      'archives' => $archives,
      'location_groups' => $locationGroups,
      'lores' => $lores,
      'sections' => $sections,
      'header_classname' => $header_classname,
      'header_up' => $header_up,
      'header_down' => $header_down,
      'category' => $category
    ]);
  }

  /**
   * @Route("/world/clan/{id}", name="world_clan")
   */
  public function showClan(Clan $clan, ClanRepository $clanRepository, Visibility $visibility): Response
  {
    if ($response = $this->accessGuard($visibility, $clan, 'clan', 'world')) {
      return $response;
    }

    $allClans = array_filter(
      $clanRepository->findByTypes(FactionType::siblingTypes($clan->getType())),
      fn (Clan $other) => $visibility->isListed($other)
    );

    return $this->render('world/clan.html.twig', [
      'clan' => $clan,
      'name' => $clan->getNom(),
      'entity' => 'clan',
      'category' => 'world',
      'record' => $clan,
      'all_clans' => $allClans,
    ]);
  }

  /**
   * @Route("/world/archive/{id}", name="world_archive")
   */
  public function showArchive(Archive $archive, ArchiveRepository $archiveRepository, Visibility $visibility): Response
  {
    if ($response = $this->accessGuard($visibility, $archive, 'archive', 'world')) {
      return $response;
    }

    $otherArchives = $archiveRepository->findAllExceptOne($archive->getId());

    return $this->render('world/archive.html.twig', [
      'record' => $archive,
      'name' => $archive->getTitre(),
      'entity' => 'archive',
      'category' => 'world',
      'other_archives' => $otherArchives
    ]);
  }

  /**
   * @Route("/world/location/{id}", name="world_location")
   */
  public function showLocation(Lieu $location, LieuRepository $locationRepository, HistoryRanker $historyRanker, SaisonRepository $seasonRepository, Visibility $visibility, Exploration $exploration): Response
  {
    if ($response = $this->accessGuard($visibility, $location, 'location', 'world')) {
      return $response;
    }

    $locations = $locationRepository->findAllSorted();
    $children = array_values(array_filter($location->getChildren()->toArray(), fn (Lieu $child) => $visibility->isReadable($child)));
    $ancestors = array_values(array_filter($exploration->ancestors($location), fn (Lieu $ancestor) => $visibility->isReadable($ancestor)));
    $otherLocations = array_values(array_filter(
      $locations,
      fn (Lieu $other) => $other->getId() !== $location->getId() && $other->getClan() === $location->getClan() && !in_array($other, $children, true) && $visibility->isReadable($other)
    ));
    shuffle($otherLocations);
    $otherLocations = array_slice($otherLocations, 0, 12);

    $history = $historyRanker->forLocation($location);

    return $this->render('world/location.html.twig', [
      'record' => $location,
      'name' => $location->getNom(),
      'entity' => 'location',
      'category' => 'world',
      'locations' => $locations,
      'other_locations' => $otherLocations,
      'children' => $children,
      'ancestors' => $ancestors,
      'breadcrumb_parents' => array_map(fn (Lieu $ancestor) => ['label' => $ancestor->getNom(), 'path' => $this->generateUrl('world_location', ['id' => $ancestor->getId()])], $ancestors),
      'history' => $history,
      'current_season' => $seasonRepository->findCourante()?->getNumero(),
    ]);
  }

  /**
   * @Route("/world/location/{id}/exploration", name="world_location_exploration")
   */
  public function showLocationExploration(Lieu $location, Visibility $visibility, Exploration $exploration): Response
  {
    if (!$visibility->isReadable($location) || !$exploration->isExplorable($location)) {
      throw $this->createNotFoundException();
    }

    return $this->render('parts/exploration-levels.html.twig', ['location' => $location, 'map_tab' => true]);
  }

  /**
   * @Route("/world/lore/{id}", name="world_lore")
   */
  public function showLore(Lore $lore, LoreRepository $loreRepository, Visibility $visibility): Response
  {
    if ($response = $this->accessGuard($visibility, $lore, 'lore', 'world')) {
      return $response;
    }

    return $this->render('world/lore.html.twig', [
      'record' => $lore,
      'name' => $lore->getNom(),
      'entity' => 'lore',
      'category' => 'world',
      'other_lores' => $loreRepository->findAllExceptOne($lore->getId()),
    ]);
  }
}
