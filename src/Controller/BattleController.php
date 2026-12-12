<?php

namespace App\Controller;

use App\Entity\Battle;
use App\Entity\Combatant;
use App\Entity\Utilisateur;
use App\Repository\BattleEventRepository;
use App\Security\GameMasterVoter;
use App\Service\BattleEngine;
use App\Service\BattlePresenter;
use App\Service\BattleRunner;
use App\Service\LiveBattles;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class BattleController extends AbstractController
{
    use CsrfTokenTrait;

    public const CSRF_TOKEN = 'battle';
    public const VIEW_PUBLIC = 'public';
    public const VIEW_PLAYER = 'player';

    private const PLAYER_ACTIONS = ['initiative', 'stance', 'turn'];
    private const GM_ACTIONS = ['start', 'pause', 'resume', 'reset', 'end', 'mode', 'correct', 'play', 'open-initiative', 'auto-initiative', 'next', 'adjust'];

    /**
     * @Route("/battle/live", name="battle_live", methods={"GET"})
     */
    public function live(LiveBattles $liveBattles): JsonResponse
    {
        $featured = $liveBattles->featured();

        if ($featured === null) {
            return $this->json(null);
        }

        return $this->json([
            'title' => $featured['battle']->getTitle(),
            'url' => $featured['url'],
            'participant' => $featured['participant'],
            'label' => $featured['label'],
        ]);
    }

    /**
     * @Route("/battle/{id}", name="battle", requirements={"id"="\d+"}, methods={"GET"})
     */
    public function show(Battle $battle, BattlePresenter $presenter): Response
    {
        $isGm = $this->isGranted(GameMasterVoter::GAME_MASTER);

        if (!$presenter->isVisible($battle, $isGm)) {
            return $this->render('element-hidden.html.twig', [], new Response('', Response::HTTP_NOT_FOUND));
        }

        return $this->render('battle/show.html.twig', [
            'battle' => $battle,
            'state' => $presenter->state($battle, $this->getUser(), $isGm),
        ]);
    }

    /**
     * @Route("/battle/{id}/state", name="battle_state", requirements={"id"="\d+"}, methods={"GET"})
     */
    public function state(Request $request, Battle $battle, BattlePresenter $presenter): JsonResponse
    {
        [$viewer, $isGm] = $this->perspective($request);
        $this->releaseSession($request);

        if (!$presenter->isVisible($battle, $isGm)) {
            return $this->json(null, Response::HTTP_NOT_FOUND);
        }

        return $this->json($presenter->state($battle, $viewer, $isGm));
    }

    /**
     * @Route("/battle/{id}/events", name="battle_events", requirements={"id"="\d+"}, methods={"GET"})
     */
    public function events(Request $request, Battle $battle, BattleEventRepository $eventRepository, BattlePresenter $presenter): JsonResponse
    {
        [, $isGm] = $this->perspective($request);
        $this->releaseSession($request);

        if (!$presenter->isVisible($battle, $isGm)) {
            return $this->json(null, Response::HTTP_NOT_FOUND);
        }

        $events = $eventRepository->findAfter($battle, (int) $request->query->get('after', 0));

        return $this->json([
            'events' => $presenter->events($events),
            'lastEventId' => $eventRepository->lastId($battle),
        ]);
    }

    /**
     * @Route("/battle/{id}/{action}", name="battle_action", requirements={"id"="\d+", "action"="[a-z-]+"}, methods={"POST"})
     */
    public function action(int $id, string $action, Request $request, BattleRunner $runner, BattleEngine $engine, BattlePresenter $presenter): JsonResponse
    {
        if (!in_array($action, array_merge(self::PLAYER_ACTIONS, self::GM_ACTIONS), true)) {
            throw $this->createNotFoundException();
        }

        if (!$this->validHeaderToken($request, self::CSRF_TOKEN)) {
            return $this->expiredPageResponse();
        }

        [$viewer, $isGm] = $this->perspective($request);
        $data = $request->getContent() === '' ? [] : json_decode($request->getContent(), true);

        if (!is_array($data)) {
            return $this->json(['error' => 'Requête invalide.'], Response::HTTP_BAD_REQUEST);
        }

        if (in_array($action, self::GM_ACTIONS, true) && !$isGm) {
            return $this->json(['error' => 'Action réservée au MJ.'], Response::HTTP_FORBIDDEN);
        }

        try {
            $battle = $runner->run($id, fn (Battle $battle) => $this->apply($action, $battle, $data, $engine, $presenter, $viewer, $isGm));
        } catch (\DomainException $exception) {
            return $this->json(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (AccessDeniedException $exception) {
            return $this->json(['error' => $exception->getMessage()], Response::HTTP_FORBIDDEN);
        }

        if ($battle === null) {
            throw $this->createNotFoundException();
        }

        return $this->json($presenter->state($battle, $viewer, $isGm));
    }

    private function apply(string $action, Battle $battle, array $data, BattleEngine $engine, BattlePresenter $presenter, ?Utilisateur $viewer, bool $isGm): void
    {
        switch ($action) {
            case 'start':
                $engine->start($battle);
                break;
            case 'pause':
                $engine->pause($battle);
                break;
            case 'resume':
                $engine->resume($battle);
                break;
            case 'reset':
                $engine->reset($battle);
                break;
            case 'end':
                $engine->end($battle, $this->text($data, 'winner'));
                break;
            case 'mode':
                $engine->setMode($battle, $this->text($data, 'mode'));
                break;
            case 'play':
                $engine->setPlayMode($battle, $this->text($data, 'mode'));
                break;
            case 'open-initiative':
                $engine->openInitiative($battle);
                break;
            case 'auto-initiative':
                $engine->setAutoInitiative($battle, $this->combatant($battle, $data['combatant'] ?? null), (bool) ($data['value'] ?? false));
                break;
            case 'stance':
                $combatant = $this->combatant($battle, $data['combatant'] ?? null);
                $this->denyUnlessGmInQuickMode($battle, $isGm);
                $this->denyUnlessPlayable($presenter, $combatant, $viewer, $isGm);
                $engine->setStance($battle, $combatant, $this->text($data, 'stance'), $isGm && !empty($data['bypass']), $data['dodge'] ?? null);
                break;
            case 'next':
                $engine->nextTurn($battle);
                break;
            case 'adjust':
                $engine->adjust($battle, $this->combatant($battle, $data['combatant'] ?? null), $this->text($data, 'field'), $data['delta'] ?? null);
                break;
            case 'initiative':
                $combatant = $this->combatant($battle, $data['combatant'] ?? null);
                $this->denyUnlessGmInQuickMode($battle, $isGm);
                $this->denyUnlessPlayable($presenter, $combatant, $viewer, $isGm);
                $engine->setInitiative($battle, $combatant, $data['value'] ?? null);
                break;
            case 'turn':
                $actor = $this->combatant($battle, $data['combatant'] ?? null);
                $this->denyUnlessPlayable($presenter, $actor, $viewer, $isGm);
                $engine->expectTurn($battle, $actor, (int) $this->text($data, 'round'));
                $engine->playTurn($battle, $actor, $this->text($data, 'stance'), (array) ($data['targets'] ?? []), [
                    'dodge' => $data['dodge'] ?? null,
                    'attacks' => (array) ($data['attacks'] ?? []),
                ]);
                break;
            case 'correct':
                $engine->correct($battle, $this->combatant($battle, $data['combatant'] ?? null), $this->text($data, 'field'), $data['value'] ?? null);
                break;
        }
    }

    private function text(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    private function combatant(Battle $battle, $id): Combatant
    {
        $combatant = is_numeric($id) ? $battle->getCombatant((int) $id) : null;

        if ($combatant === null) {
            throw new \DomainException('Participant inconnu.');
        }

        return $combatant;
    }

    private function denyUnlessGmInQuickMode(Battle $battle, bool $isGm): void
    {
        if ($battle->isQuick() && !$isGm) {
            throw new AccessDeniedException('En mode rapide, le MJ conduit le combat.');
        }
    }

    private function denyUnlessPlayable(BattlePresenter $presenter, Combatant $combatant, ?Utilisateur $viewer, bool $isGm): void
    {
        if (!$presenter->canPlay($combatant, $viewer, $isGm)) {
            throw new AccessDeniedException("Ce personnage n'est pas le vôtre.");
        }
    }

    private function perspective(Request $request): array
    {
        switch ($request->query->get('view')) {
            case self::VIEW_PUBLIC:
                return [null, false];
            case self::VIEW_PLAYER:
                return [$this->getUser(), false];
            default:
                return [$this->getUser(), $this->isGranted(GameMasterVoter::GAME_MASTER)];
        }
    }

    private function releaseSession(Request $request): void
    {
        if ($request->hasSession() && $request->getSession()->isStarted()) {
            $request->getSession()->save();
        }
    }
}
