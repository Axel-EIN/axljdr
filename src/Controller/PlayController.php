<?php

namespace App\Controller;

use App\Repository\LieuRepository;
use App\Repository\PlayStateRepository;
use App\Service\CurrentPlayer;
use App\Service\ScenePlayer;
use App\Service\XpRanker;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class PlayController extends AbstractController
{
    use PlayFrameTrait;

    /**
     * @Route("/play", name="play", methods={"GET"})
     */
    public function index(ScenePlayer $scenePlayer, LieuRepository $locationRepository, CurrentPlayer $currentPlayer, XpRanker $xpRanker): Response
    {
        $character = $currentPlayer->mainCharacter();

        return $this->render('play/index.html.twig', [
            'frame' => $this->renderPlayFrame($scenePlayer, $locationRepository, $currentPlayer->navigatingCharacter()),
            'character' => $character,
            'status' => $character === null ? null : $xpRanker->statusOf($character),
        ]);
    }

    /**
     * @Route("/play/version", name="play_version", methods={"GET"})
     */
    public function version(PlayStateRepository $playStateRepository): JsonResponse
    {
        return $this->noStore(new JsonResponse(['version' => $playStateRepository->currentVersion()]));
    }

    /**
     * @Route("/play/frame", name="play_frame", methods={"GET"})
     */
    public function frame(ScenePlayer $scenePlayer, LieuRepository $locationRepository, CurrentPlayer $currentPlayer): Response
    {
        return $this->noStore(new Response($this->renderPlayFrame($scenePlayer, $locationRepository, $currentPlayer->navigatingCharacter())));
    }

    private function noStore(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
