<?php

namespace App\Controller;

use App\Entity\PlanMarker;
use App\Form\AdminMarkerType;
use App\Repository\LieuRepository;
use App\Service\FileHandler;
use Doctrine\ORM\EntityManagerInterface;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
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
  public function addMarker(Request $request, LieuRepository $locationRepository, EntityManagerInterface $em, FileHandler $fileHandler): Response
  {
    $location = $locationRepository->find($request->query->getInt('location'));
    if ($location === null) {
      throw $this->createNotFoundException('Lieu introuvable.');
    }

    $plan = $request->query->get('plan');
    $plan = isset(PlanMarker::PLANS[$plan]) ? $plan : PlanMarker::INTERIOR;
    $marker = PlanMarker::nextOn($location, $plan);

    $form = $this->container->get('form.factory')->createNamed(AdminMarkerType::nameFor($marker), AdminMarkerType::class, $marker);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
      $this->storeImage($form, $marker, $fileHandler);
      $em->persist($marker);
      $this->attachTarget($marker);
      $em->flush();
      $this->addFlash('success', 'Le marqueur a bien été ajouté.');

      return $this->backToLocation($request, $marker);
    }

    return $this->render('back_office/create.html.twig', [
      'entity' => 'marker',
      'label' => 'Marqueur',
      'article' => 'un',
      'marker' => $marker,
      'form' => $form->createView(),
      'cancel_path' => $this->locationUrl($request, $marker),
    ]);
  }

  /**
   * @Route("/admin/marker/{id}/edit", name="admin_marker_edit")
   * @IsGranted("ROLE_GM")
   */
  public function editMarker(Request $request, PlanMarker $marker, EntityManagerInterface $em, FileHandler $fileHandler): Response
  {
    $form = $this->container->get('form.factory')->createNamed(AdminMarkerType::nameFor($marker), AdminMarkerType::class, $marker);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
      $this->storeImage($form, $marker, $fileHandler);
      $this->attachTarget($marker);
      $em->flush();
      $this->addFlash('success', 'Le marqueur a bien été modifié.');

      return $this->backToLocation($request, $marker);
    }

    return $this->renderForm('back_office/edit.html.twig', [
      'entity' => 'marker',
      'label' => 'Marqueur',
      'article' => 'un',
      'marker' => $marker,
      'form' => $form,
      'cancel_path' => $this->locationUrl($request, $marker),
    ]);
  }

  /**
   * @Route("/admin/marker/{id}/delete", name="admin_marker_delete", methods={"POST"})
   * @IsGranted("ROLE_GM")
   */
  public function deleteMarker(Request $request, PlanMarker $marker, EntityManagerInterface $em, FileHandler $fileHandler): Response
  {
    if (!$this->validToken($request, 'delete-marker' . $marker->getId())) {
      return $this->redirectToRoute('admin_marker_edit', ['id' => $marker->getId()]);
    }

    $fileHandler->handle(null, $marker->getImage(), null, 'lieux');
    $em->remove($marker);
    $em->flush();
    $this->addFlash('success', 'Le marqueur a bien été supprimé.');

    return $this->backToLocation($request, $marker);
  }

  private function storeImage(FormInterface $form, PlanMarker $marker, FileHandler $fileHandler): void
  {
    $file = $form->get('image')->getData();
    $removed = $form->has('removeImage') && $form->get('removeImage')->getData();
    if (empty($file) && !$removed) {
      return;
    }

    $prefix = 'lieu-' . $marker->getLocation()->getNom() . '-marqueur';
    $marker->setImage($fileHandler->handle($file, $marker->getImage(), $prefix, 'lieux', 'landscape720'));
  }

  private function attachTarget(PlanMarker $marker): void
  {
    $target = $marker->getTarget();
    $location = $marker->getLocation();
    if ($target === null || $marker->isSelf() || $target->getParent() === $location) {
      return;
    }

    if ($target->getParent() !== null) {
      $this->addFlash('warning', sprintf('%s se trouve dans %s, pas dans %s : vérifiez le lieu parent.', $target->getNom(), $target->getParent()->getNom(), $location->getNom()));
    } elseif (!$target->canBeInside($location)) {
      $this->addFlash('warning', sprintf('%s contient %s : il ne peut pas s\'y trouver.', $target->getNom(), $location->getNom()));
    } else {
      $target->setParent($location);
      $this->addFlash('success', sprintf('%s se trouve maintenant dans %s.', $target->getNom(), $location->getNom()));
    }
  }

  private function backToLocation(Request $request, PlanMarker $marker): Response
  {
    return $this->redirect($this->locationUrl($request, $marker));
  }

  private function locationUrl(Request $request, PlanMarker $marker): string
  {
    $section = [
      PlanMarker::SURROUNDINGS => 'location-surroundings-collapse',
      PlanMarker::EXTERIOR => 'location-exterior-collapse',
    ][$marker->getPlan()] ?? 'location-plan-collapse';

    return $this->generateUrl('admin_location_edit', ['id' => $marker->getLocation()->getId(), 'redirect' => $request->query->get('redirect'), '_fragment' => $section]);
  }
}
