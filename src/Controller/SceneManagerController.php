<?php

namespace App\Controller;

use App\Entity\Battle;
use App\Entity\Lieu;
use App\Entity\Personnage;
use App\Entity\PlanMarker;
use App\Entity\PlayState;
use App\Entity\Stage;
use App\Form\AdminBattleType;
use App\Form\AdminStageType;
use App\Repository\BattleRepository;
use App\Repository\LieuRepository;
use App\Repository\PlanMarkerRepository;
use App\Repository\StageRepository;
use App\Security\GameMasterVoter;
use App\Service\BattleEditor;
use App\Service\BattleEngine;
use App\Service\BattlePresenter;
use App\Service\BattleRunner;
use App\Service\Exploration;
use App\Service\ScenePlayer;
use App\Service\StageEditor;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @IsGranted(GameMasterVoter::GAME_MASTER)
 */
class SceneManagerController extends AbstractController
{
  use CsrfTokenTrait;
  use PlayFrameTrait;

  private const TOKEN = 'scene-player';
  private const ALL = ['bar', 'gm_scene', 'gm_overlay', 'stages', 'cast', 'location', 'ambience', 'battle'];
  private const PART_VARIABLES = [
    'bar' => ['state', 'sides_ready'],
    'gm_scene' => ['state', 'cast', 'players', 'players_outside_cast', 'npcs_outside_cast', 'locations', 'battle_state'],
    'gm_overlay' => ['state', 'places', 'place_markers'],
    'stages' => ['state', 'stages', 'stage_on_screen'],
    'cast' => ['state', 'group', 'group_outside_cast', 'players', 'players_outside_group', 'npcs_outside_group'],
    'location' => ['state', 'known', 'linked', 'places'],
    'ambience' => ['state'],
    'battle' => ['state', 'cast', 'sides_ready', 'battles', 'missing_stats'],
    'dock' => ['state', 'group'],
  ];

  private $scenePlayer;
  private $stageRepository;
  private $locationRepository;
  private $battleRepository;
  private $battlePresenter;
  private $battleEditor;

  public function __construct(ScenePlayer $scenePlayer, StageRepository $stageRepository, LieuRepository $locationRepository, BattleRepository $battleRepository, BattlePresenter $battlePresenter, BattleEditor $battleEditor)
  {
    $this->scenePlayer = $scenePlayer;
    $this->stageRepository = $stageRepository;
    $this->locationRepository = $locationRepository;
    $this->battleRepository = $battleRepository;
    $this->battlePresenter = $battlePresenter;
    $this->battleEditor = $battleEditor;
  }

  /**
   * @Route("/scene-manager", name="scene_manager", methods={"GET"})
   */
  public function index(): Response
  {
    return $this->render('scene_manager/index.html.twig', $this->context([...self::ALL, 'dock']) + [
      'frame' => $this->renderPlayFrame($this->scenePlayer, $this->locationRepository),
    ]);
  }

  /**
   * @Route("/scene-manager/show/{id}", name="scene_manager_show", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function show(Request $request, Stage $stage): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->show($stage), self::ALL);
  }

  /**
   * @Route("/scene-manager/back", name="scene_manager_back", methods={"POST"})
   */
  public function back(Request $request): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->back(), self::ALL);
  }

  /**
   * @Route("/scene-manager/explore", name="scene_manager_explore", methods={"POST"})
   */
  public function explore(Request $request, PlanMarkerRepository $markerRepository): JsonResponse
  {
    return $this->act($request, fn () => $this->exploreFrom($request, $markerRepository), self::ALL);
  }

  /**
   * @Route("/scene-manager/location", name="scene_manager_location", methods={"POST"})
   */
  public function changeLocation(Request $request): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->changeLocation($this->optional($request, 'location') === null ? null : $this->locationOf($request->request->get('location'))), ['location', 'gm_overlay']);
  }

  /**
   * @Route("/scene-manager/follow", name="scene_manager_follow", methods={"POST"})
   */
  public function follow(Request $request, PlanMarkerRepository $markerRepository): JsonResponse
  {
    return $this->act($request, fn () => $this->exploreFrom($request, $markerRepository), ['location']);
  }

  /**
   * @Route("/scene-manager/ambience", name="scene_manager_ambience", methods={"POST"})
   */
  public function ambience(Request $request): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->changeAmbience((string) $request->request->get('field'), $this->optional($request, 'value')), ['ambience', 'gm_overlay']);
  }

  /**
   * @Route("/scene-manager/pause", name="scene_manager_pause", methods={"POST"})
   */
  public function pause(Request $request): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->pause(), ['bar', 'gm_overlay']);
  }

  /**
   * @Route("/scene-manager/resume", name="scene_manager_resume", methods={"POST"})
   */
  public function resume(Request $request): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->resume(), ['bar', 'gm_overlay']);
  }

  /**
   * @Route("/scene-manager/end", name="scene_manager_end", methods={"POST"})
   */
  public function end(Request $request): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->idle(), self::ALL);
  }

  /**
   * @Route("/scene-manager/refresh", name="scene_manager_refresh", methods={"POST"})
   */
  public function refresh(Request $request): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->refresh(), []);
  }

  /**
   * @Route("/scene-manager/cast/{id}/add", name="scene_manager_cast_add", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function addCharacter(Request $request, Personnage $character): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->addCharacter($character), $this->castParts());
  }

  /**
   * @Route("/scene-manager/cast/party", name="scene_manager_cast_party", methods={"POST"})
   */
  public function addParty(Request $request): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->addParty(), $this->castParts());
  }

  /**
   * @Route("/scene-manager/cast/{id}/remove", name="scene_manager_cast_remove", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function removeCharacter(Request $request, Personnage $character): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->removeCharacter($character), $this->castParts());
  }

  /**
   * @Route("/scene-manager/group/{id}/add", name="scene_manager_group_add", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function addToGroup(Request $request, Personnage $character): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->addToGroup($character), ['cast']);
  }

  /**
   * @Route("/scene-manager/group/party", name="scene_manager_group_party", methods={"POST"})
   */
  public function addPartyToGroup(Request $request): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->addPartyToGroup(), ['cast']);
  }

  /**
   * @Route("/scene-manager/group/{id}/remove", name="scene_manager_group_remove", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function removeFromGroup(Request $request, Personnage $character): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->removeFromGroup($character), ['cast']);
  }

  /**
   * @Route("/scene-manager/group/auto", name="scene_manager_group_auto", methods={"POST"})
   */
  public function autoImportGroup(Request $request): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->setImportGroup($request->request->get('value') === '1'), ['cast']);
  }

  /**
   * @Route("/scene-manager/group/import", name="scene_manager_group_import", methods={"POST"})
   */
  public function importGroup(Request $request): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->importGroup(), $this->castParts());
  }

  /**
   * @Route("/scene-manager/cast/{id}/swap", name="scene_manager_cast_swap", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function swapSide(Request $request, Personnage $character): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->swapSide($character), $this->castParts());
  }

  /**
   * @Route("/scene-manager/reveal/marker/{id}", name="scene_manager_reveal_marker", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function revealMarker(Request $request, PlanMarker $marker): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->revealMarker($marker), []);
  }

  /**
   * @Route("/scene-manager/reveal/location/{id}", name="scene_manager_reveal_location", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function revealLocation(Request $request, Lieu $location): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->revealLocation($location), ['location']);
  }

  /**
   * @Route("/scene-manager/reveal/character/{id}", name="scene_manager_reveal_character", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function revealCharacter(Request $request, Personnage $character): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->revealCharacter($character), $this->castParts());
  }

  /**
   * @Route("/scene-manager/exploration", name="scene_manager_exploration", methods={"GET"})
   */
  public function exploration(Request $request, Exploration $exploration): Response
  {
    $location = $this->locationOf($request->query->get('location'));

    if (!$exploration->isExplorable($location)) {
      throw $this->createNotFoundException('Lieu sans plan à explorer.');
    }

    return $this->render('parts/exploration-levels.html.twig', ['location' => $location, 'map_tab' => true, 'live' => 'gm']);
  }

  /**
   * @Route("/scene-manager/stage/create", name="scene_manager_stage_create", methods={"GET", "POST"})
   */
  public function createStage(Request $request, StageEditor $stageEditor): Response
  {
    $stage = new Stage();
    $location = $request->query->get('location');

    if ($this->scenePlayer->state()->importsGroup()) {
      foreach ($this->scenePlayer->group() as $character) {
        $stage->addCharacter($character);
      }
    }

    if ($location !== null) {
      $stage->setLocation($this->locationOf($location));
    }

    return $this->stageForm($request, $stage, $stageEditor, 'La Scène de jeu a bien été ajoutée.', $request->query->getBoolean('show'));
  }

  /**
   * @Route("/scene-manager/stage/pick", name="scene_manager_stage_pick", methods={"GET"})
   */
  public function pickStage(): Response
  {
    $location = $this->scenePlayer->state()->getLocation();
    $stages = $this->stageRepository->findAllOrdered();

    return $this->render('scene_manager/_stage_pick.html.twig', [
      'location' => $location,
      'linked' => array_values(array_filter($stages, fn (Stage $stage) => $location !== null && $stage->getLocation() === $location)),
      'others' => array_values(array_filter($stages, fn (Stage $stage) => $location === null || $stage->getLocation() !== $location)),
    ]);
  }

  /**
   * @Route("/scene-manager/stage/{id}/edit", name="scene_manager_stage_edit", requirements={"id"="\d+"}, methods={"GET", "POST"})
   */
  public function editStage(Request $request, Stage $stage, StageEditor $stageEditor): Response
  {
    return $this->stageForm($request, $stage, $stageEditor, 'La Scène de jeu a bien été modifiée.');
  }

  /**
   * @Route("/scene-manager/stage/{id}/delete", name="scene_manager_stage_delete", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function deleteStage(Request $request, Stage $stage, StageEditor $stageEditor): JsonResponse
  {
    return $this->act($request, fn () => $stageEditor->delete($stage), self::ALL, 'La Scène de jeu a bien été supprimée.');
  }

  /**
   * @Route("/scene-manager/battles", name="scene_manager_battles", methods={"GET"})
   */
  public function battles(): JsonResponse
  {
    return $this->respond(['battle']);
  }

  /**
   * @Route("/scene-manager/battle/{id}/start", name="scene_manager_battle_start", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function startBattle(Request $request, int $id, BattleRunner $battleRunner, BattleEngine $battleEngine): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->showBattle($this->runBattle($battleRunner, $id, fn (Battle $battle) => $battleEngine->start($battle))), self::ALL);
  }

  /**
   * @Route("/scene-manager/battle/quick", name="scene_manager_battle_quick", methods={"POST"})
   */
  public function quickBattle(Request $request, BattleRunner $battleRunner, BattleEngine $battleEngine): JsonResponse
  {
    return $this->act($request, function () use ($request, $battleRunner, $battleEngine) {
      $stage = $this->scenePlayer->state()->getStage();
      $battle = $this->battleEditor->createFromCast($this->scenePlayer->quickBattleTitle(), $this->scenePlayer->cast(), $request->request->has('in_scene') ? $stage : null);
      $this->scenePlayer->showBattle($this->runBattle($battleRunner, $battle->getId(), fn (Battle $battle) => $battleEngine->start($battle)));
    }, self::ALL);
  }

  /**
   * @Route("/scene-manager/battle/{id}/show", name="scene_manager_battle_show", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function showBattle(Request $request, Battle $battle): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->showBattle($battle), self::ALL);
  }

  /**
   * @Route("/scene-manager/battle/{id}/pause", name="scene_manager_battle_pause", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function pauseBattle(Request $request, int $id, BattleRunner $battleRunner, BattleEngine $battleEngine): JsonResponse
  {
    return $this->act($request, fn () => $this->runBattle($battleRunner, $id, fn (Battle $battle) => $battleEngine->pause($battle)), ['battle']);
  }

  /**
   * @Route("/scene-manager/battle/{id}/resume", name="scene_manager_battle_resume", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function resumeBattle(Request $request, int $id, BattleRunner $battleRunner, BattleEngine $battleEngine): JsonResponse
  {
    return $this->act($request, fn () => $this->runBattle($battleRunner, $id, fn (Battle $battle) => $battleEngine->resume($battle)), ['battle']);
  }

  /**
   * @Route("/scene-manager/battle/{id}/end", name="scene_manager_battle_end", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function endBattle(Request $request, int $id, BattleRunner $battleRunner, BattleEngine $battleEngine): JsonResponse
  {
    return $this->act($request, function () use ($request, $id, $battleRunner, $battleEngine) {
      $battle = $this->runBattle($battleRunner, $id, fn (Battle $battle) => $battleEngine->end($battle, (string) $request->request->get('winner', Battle::WINNER_NONE)));

      if ($this->scenePlayer->state()->getBattle() === $battle) {
        $this->scenePlayer->leaveBattle();
      }
    }, self::ALL);
  }

  /**
   * @Route("/scene-manager/battle/leave", name="scene_manager_battle_leave", methods={"POST"})
   */
  public function leaveBattle(Request $request): JsonResponse
  {
    return $this->act($request, fn () => $this->scenePlayer->leaveBattle(), self::ALL);
  }

  /**
   * @Route("/scene-manager/battle/{id}/delete", name="scene_manager_battle_delete", requirements={"id"="\d+"}, methods={"POST"})
   */
  public function deleteBattle(Request $request, Battle $battle): JsonResponse
  {
    return $this->act($request, fn () => $this->battleEditor->delete($battle), self::ALL, 'Le combat a bien été supprimé.');
  }

  /**
   * @Route("/scene-manager/battle/create", name="scene_manager_battle_create", methods={"GET", "POST"})
   */
  public function createBattle(Request $request): Response
  {
    return $this->battleForm($request, new Battle(), 'Le combat a bien été ajouté.');
  }

  /**
   * @Route("/scene-manager/battle/{id}/edit", name="scene_manager_battle_edit", requirements={"id"="\d+"}, methods={"GET", "POST"})
   */
  public function editBattle(Request $request, Battle $battle): Response
  {
    return $this->battleForm($request, $battle, 'Le combat a bien été modifié.');
  }

  private function stageForm(Request $request, Stage $stage, StageEditor $stageEditor, string $message, bool $show = false): Response
  {
    $form = $this->createForm(AdminStageType::class, $stage, [
      'action' => $stage->getId() === null ? $this->generateUrl('scene_manager_stage_create', $show ? ['show' => 1] : []) : $this->generateUrl('scene_manager_stage_edit', ['id' => $stage->getId()]),
    ]);
    $form->handleRequest($request);

    if (!$form->isSubmitted()) {
      return $this->render('scene_manager/_stage_form.html.twig', ['form' => $form->createView(), 'stage' => $stage]);
    }

    if (!$form->isValid()) {
      return $this->json([
        'form' => $this->renderView('scene_manager/_stage_form.html.twig', ['form' => $form->createView(), 'stage' => $stage]),
      ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    $stageEditor->save($stage, $form, $request->request->get('remove_image') === '1');

    if ($show) {
      $this->scenePlayer->show($stage);

      return $this->respond(self::ALL, $message, ['stage' => $stage->getId()]);
    }

    $current = $this->scenePlayer->state()->getStage() === $stage && $this->scenePlayer->state()->getMode() === PlayState::STAGE;

    return $this->respond($current ? ['stages', 'location', 'gm_scene'] : ['stages', 'location'], $message, ['stage' => $stage->getId()]);
  }

  private function battleForm(Request $request, Battle $battle, string $message): Response
  {
    $form = $this->battleFormOf($battle);
    $form->handleRequest($request);

    if (!$form->isSubmitted()) {
      return $this->render('scene_manager/_battle_form.html.twig', ['form' => $form->createView(), 'battle' => $battle]);
    }

    if (!$form->isValid() || !$this->battleEditor->save($battle, $form, $request->request->all('quick'), $request->request->get('remove_background') === '1')) {
      return $this->json([
        'form' => $this->renderView('scene_manager/_battle_form.html.twig', ['form' => $form->createView(), 'battle' => $battle]),
      ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    $parts = $this->scenePlayer->state()->getBattle() === $battle ? ['battle', 'gm_scene'] : ['battle'];
    $warning = $this->battleEditor->missingStats($battle);

    if ($warning === null) {
      return $this->respond($parts, $message);
    }

    return $this->respond($parts, null, [
      'warning' => $warning,
      'title' => sprintf('Modifier « %s »', $battle->getTitle()),
      'form' => $this->renderView('scene_manager/_battle_form.html.twig', ['form' => $this->battleFormOf($battle)->createView(), 'battle' => $battle]),
    ]);
  }

  private function battleFormOf(Battle $battle): FormInterface
  {
    $form = $this->createForm(AdminBattleType::class, $battle, [
      'action' => $battle->getId() === null ? $this->generateUrl('scene_manager_battle_create') : $this->generateUrl('scene_manager_battle_edit', ['id' => $battle->getId()]),
    ]);
    $this->battleEditor->prepare($battle, $form);

    return $form;
  }

  private function runBattle(BattleRunner $battleRunner, int $id, callable $apply): Battle
  {
    $battle = $battleRunner->run($id, $apply);

    if ($battle === null) {
      throw $this->createNotFoundException('Combat introuvable.');
    }

    return $battle;
  }

  private function act(Request $request, callable $action, array $parts, ?string $message = null): JsonResponse
  {
    if (!$this->validHeaderToken($request, self::TOKEN)) {
      return $this->expiredPageResponse();
    }

    try {
      $extra = $action();
    } catch (\InvalidArgumentException | \DomainException $exception) {
      return $this->json(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    return $this->respond($parts, $message, is_array($extra) ? $extra : []);
  }

  private function respond(array $parts, ?string $message = null, array $extra = []): JsonResponse
  {
    $parts = $parts === [] ? [] : [...$parts, 'dock'];
    $context = $this->context($parts);
    $html = [];

    foreach ($parts as $part) {
      $html[$part] = $this->renderView('scene_manager/_' . $part . '.html.twig', $context);
    }

    return $this->json(['version' => $this->scenePlayer->state()->getVersion(), 'parts' => $html, 'message' => $message] + $extra);
  }

  private function castParts(): array
  {
    return $this->scenePlayer->state()->getMode() === PlayState::STAGE ? ['bar', 'cast', 'gm_scene', 'battle'] : ['bar', 'cast', 'battle'];
  }

  private function context(array $parts): array
  {
    $state = $this->scenePlayer->state();
    $location = $state->getLocation();
    $battle = $state->getBattle();
    $values = [
      'state' => fn () => $state,
      'cast' => fn () => $this->scenePlayer->cast(),
      'sides_ready' => fn () => $this->scenePlayer->sidesReady(),
      'group' => fn () => $this->scenePlayer->group(),
      'group_outside_cast' => fn () => $this->scenePlayer->groupOutsideCast(),
      'players' => fn () => $this->scenePlayer->party(),
      'players_outside_group' => fn () => $this->scenePlayer->playersOutsideGroup(),
      'players_outside_cast' => fn () => $this->scenePlayer->playersOutsideCast(),
      'npcs_outside_group' => fn () => $this->scenePlayer->npcsOutsideGroup(),
      'npcs_outside_cast' => fn () => $this->scenePlayer->npcsOutsideCast(),
      'stages' => fn () => $this->stageRepository->findAllOrdered(),
      'stage_on_screen' => fn () => $this->scenePlayer->stageOnScreen(),
      'linked' => fn () => $location === null ? [] : $this->stageRepository->findByLocation($location),
      'known' => fn () => $location === null || $this->scenePlayer->partySees($location),
      'place_markers' => fn () => $location === null ? [] : $this->scenePlayer->showableMarkers($location),
      'places' => fn () => $this->locationRepository->findBy([], ['nom' => 'ASC']),
      'locations' => fn () => $state->getMode() === PlayState::EXPLORATION ? $this->locationRepository->findAllSorted() : [],
      'battles' => fn () => $this->battleRepository->findBy([], ['id' => 'DESC']),
      'missing_stats' => fn (array $context) => $this->battleEditor->missingStatsOf($context['battles']),
      'battle_state' => fn () => $battle === null ? null : $this->battlePresenter->state($battle, $this->getUser(), true),
    ];
    $needed = array_merge([], ...array_map(fn (string $part) => self::PART_VARIABLES[$part], $parts));
    $context = [];

    foreach (array_intersect_key($values, array_flip($needed)) as $key => $value) {
      $context[$key] = $value($context);
    }

    return $context;
  }

  private function exploreFrom(Request $request, PlanMarkerRepository $markerRepository): bool
  {
    return $this->scenePlayer->explore($this->locationOf($request->request->get('location')), $this->optional($request, 'level'), $this->markerOf($request, $markerRepository));
  }

  private function locationOf($id): Lieu
  {
    $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $location = $id === false ? null : $this->locationRepository->find($id);

    if ($location === null) {
      throw $this->createNotFoundException('Lieu introuvable.');
    }

    return $location;
  }

  private function markerOf(Request $request, PlanMarkerRepository $markerRepository): ?PlanMarker
  {
    $marker = filter_var($request->request->get('marker'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    return $marker === false ? null : $markerRepository->find($marker);
  }

  private function optional(Request $request, string $key): ?string
  {
    $value = $request->request->get($key);

    return is_string($value) && $value !== '' ? $value : null;
  }
}
