<?php

namespace App\Controller;

use App\Entity\PlanMarker;
use App\Form\AdminMarkerType;
use App\Repository\LieuRepository;
use Doctrine\ORM\EntityManagerInterface;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class AdminMarkerController extends AbstractController
{
  use CsrfTokenTrait;

  /**
   * @Route("/admin/marker/create", name="admin_marker_create")
   * @IsGranted("ROLE_GM")
   */
  public function addMarker(Request $request, LieuRepository $locationRepository, EntityManagerInterface $em): Response
  {
    $location = $locationRepository->find($request->query->getInt('location'));
    if ($location === null) {
      throw $this->createNotFoundException('Lieu introuvable.');
    }

    $plan = $request->query->get('plan');
    $plan = isset(PlanMarker::PLANS[$plan]) ? $plan : PlanMarker::INTERIOR;
    $marker = (new PlanMarker())
      ->setLocation($location)
      ->setPlan($plan)
      ->setPosition(count($location->getMarkersOf($plan)) + 1);

    $form = $this->createForm(AdminMarkerType::class, $marker);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
      $em->persist($marker);
      $em->flush();
      $this->addFlash('success', 'Le marqueur a bien été ajouté.');

      return $this->backToLocation($marker);
    }

    return $this->render('back_office/create.html.twig', [
      'entity' => 'marker',
      'label' => 'Marqueur',
      'article' => 'un',
      'marker' => $marker,
      'form' => $form->createView(),
    ]);
  }

  /**
   * @Route("/admin/marker/{id}/edit", name="admin_marker_edit")
   * @IsGranted("ROLE_GM")
   */
  public function editMarker(Request $request, PlanMarker $marker, EntityManagerInterface $em): Response
  {
    $form = $this->createForm(AdminMarkerType::class, $marker);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
      $em->flush();
      $this->addFlash('success', 'Le marqueur a bien été modifié.');

      return $this->backToLocation($marker);
    }

    return $this->renderForm('back_office/edit.html.twig', [
      'entity' => 'marker',
      'label' => 'Marqueur',
      'article' => 'un',
      'marker' => $marker,
      'form' => $form,
    ]);
  }

  /**
   * @Route("/admin/marker/{id}/delete", name="admin_marker_delete", methods={"POST"})
   * @IsGranted("ROLE_GM")
   */
  public function deleteMarker(Request $request, PlanMarker $marker, EntityManagerInterface $em): Response
  {
    if (!$this->validToken($request, 'delete-marker' . $marker->getId())) {
      return $this->redirectToRoute('admin_marker_edit', ['id' => $marker->getId()]);
    }

    $em->remove($marker);
    $em->flush();
    $this->addFlash('success', 'Le marqueur a bien été supprimé.');

    return $this->backToLocation($marker);
  }

  private function backToLocation(PlanMarker $marker): Response
  {
    return $this->redirectToRoute('admin_location_edit', ['id' => $marker->getLocation()->getId(), '_fragment' => 'part-location-collapse']);
  }
}
