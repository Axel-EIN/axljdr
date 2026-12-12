<?php

namespace App\Controller;

use App\Entity\Stage;
use App\Form\AdminStageType;
use App\Repository\StageRepository;
use App\Service\ScenePlayer;
use App\Service\StageEditor;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class AdminStageController extends AbstractController
{
  use CsrfTokenTrait;

  private const LABELS = [
    'label' => 'Scène de jeu',
    'article' => 'une',
  ];

  /**
   * @Route("/admin/scene-player", name="admin_stage")
   * @IsGranted("ROLE_GM")
   */
  public function viewAdminStages(StageRepository $stageRepository, ScenePlayer $scenePlayer): Response
  {
    $onScreen = $scenePlayer->stageOnScreen();

    return $this->render('admin_stage/index.html.twig', self::LABELS + [
      'elements' => $stageRepository->findAllOrdered(),
      'element' => 'stage',
      'labels' => 'Scènes de jeu',
      'gender' => 'F',
      'delete_warnings' => $onScreen === null ? [] : [$onScreen->getId() => ScenePlayer::SHOWN_STAGE_WARNING],
      'table_cols' => [
        'image:Image:image:NA_169',
        'title:Titre:bold',
        'location.nom:Lieu',
        'characters:Participants:list:nomComplet',
        'timeOfDayLabel:Moment',
        'weatherLabel:Météo',
        'position:Position:number',
      ],
    ]);
  }

  /**
   * @Route("/admin/scene-player/stage/create", name="admin_stage_create")
   * @IsGranted("ROLE_GM")
   */
  public function addStage(Request $request, StageEditor $stageEditor): Response
  {
    $stage = new Stage();
    $form = $this->createForm(AdminStageType::class, $stage);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
      $stageEditor->save($stage, $form, $request->request->get('remove_image') === '1');
      $this->addFlash('success', 'La Scène de jeu a bien été ajoutée.');

      return $this->redirectToRoute('admin_stage');
    }

    return $this->renderForm('back_office/create.html.twig', self::LABELS + [
      'entity' => 'stage',
      'stage' => $stage,
      'form' => $form,
    ]);
  }

  /**
   * @Route("/admin/scene-player/stage/{id}/edit", name="admin_stage_edit", requirements={"id"="\d+"})
   * @IsGranted("ROLE_GM")
   */
  public function editStage(Request $request, Stage $stage, StageEditor $stageEditor): Response
  {
    $form = $this->createForm(AdminStageType::class, $stage);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
      $stageEditor->save($stage, $form, $request->request->get('remove_image') === '1');
      $this->addFlash('success', 'La Scène de jeu a bien été modifiée.');

      return $this->redirectToRoute('admin_stage');
    }

    return $this->renderForm('back_office/edit.html.twig', self::LABELS + [
      'entity' => 'stage',
      'stage' => $stage,
      'form' => $form,
    ]);
  }

  /**
   * @Route("/admin/scene-player/stage/{id}/delete", name="admin_stage_delete", requirements={"id"="\d+"}, methods={"POST"})
   * @IsGranted("ROLE_GM")
   */
  public function deleteStage(Request $request, Stage $stage, StageEditor $stageEditor): Response
  {
    if ($this->validToken($request, 'delete' . $stage->getId())) {
      $stageEditor->delete($stage);
      $this->addFlash('success', 'La Scène de jeu a bien été supprimée.');
    }

    return $this->redirectToRoute('admin_stage');
  }
}
