<?php

namespace App\Controller;

use App\Service\TableFilter;
use App\Service\DeletionGuard;
use App\Entity\Lieu;
use App\Entity\PlanMarker;
use App\Service\FileHandler;
use App\Form\AdminLocationType;
use App\Form\AdminMarkerType;
use App\Repository\LieuRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\IsGranted;
use App\Service\NameTagger;
use App\Service\Unlocker;

class AdminLocationController extends AbstractController
{
    use CsrfTokenTrait;

  private const TABLE_FILTERS = [
    'clan.nom:Clan',
  ];

  /**
   * @Route("/admin/location", name="admin_location")
   * @IsGranted("ROLE_GM")
   */
  public function viewAdminLocations(LieuRepository $locationRepository): Response {
    $locations = $locationRepository->findBy( [] , ['id' => 'DESC'] );

    return $this->render('back_office/list-element.html.twig', [
      'elements' => $locations,
      'element' => 'location',
      'label' => 'Lieu',
      'labels' => 'Lieux',
      'gender' => 'M',
      'article' => 'un',
      'table_filters' => self::TABLE_FILTERS,
      'table_cols' => [
        'image:Image:image:NA_LIEU',
        'icone:Icone:symbol:NA_LIEU_ICO',
        'nom:Nom::bold',
        'surnom',
        'clan.nom:Clan',
        'type:Type',
        'population:Population:number',
        'description:Description:bool',
        'locX:LocX:number',
        'locY:LocY:number',
        'regionDesc:RégionText:bool',
        'planMap:Plan:bool',
        'planDesc:PlanText:bool',
        'parent.nom:Dans',
        'surroundingsMap:Alentours:bool',
        'surroundingsDesc:AlentoursText:bool',
        'exteriorMap:Extérieur:bool',
        'exteriorDesc:ExtérieurText:bool',
        'access:Accès:access',
        'publishedAt:Publié le:date',
      ],
    ]);
  }

  /**
   * @Route("/admin/location/create", name="admin_location_create")
   * @IsGranted("ROLE_GM")
   */
  public function addLocation(Request $request, EntityManagerInterface $em, FileHandler $fileHandler, NameTagger $nameTagger, Unlocker $unlocker, TableFilter $tableFilter) {

    $location = new Lieu;
    $tableFilter->prefill($location, self::TABLE_FILTERS, $request->query->all('filter'));
    $form = $this->createForm(AdminLocationType::class, $location);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {

      $newImage = $form->get('image')->getData();
      if (!empty($newImage)) {
        $prefix = 'lieu-' . $location->getNom() . '-image';
        $location->setImage($fileHandler->handle($newImage, null, $prefix, 'lieux', 'landscape720'));
      }

      $newPlan = $form->get('planMap')->getData();
      if (!empty($newPlan)) {
        $prefix = 'lieu-' . $location->getNom() . '-plan';
        $location->setPlanMap($fileHandler->handle($newPlan, null, $prefix, 'lieux', 'map1920'));
      }

      $newSurroundings = $form->get('surroundingsMap')->getData();
      if (!empty($newSurroundings)) {
        $prefix = 'lieu-' . $location->getNom() . '-alentours';
        $location->setSurroundingsMap($fileHandler->handle($newSurroundings, null, $prefix, 'lieux', 'map1920'));
      }

      $newExterior = $form->get('exteriorMap')->getData();
      if (!empty($newExterior)) {
        $prefix = 'lieu-' . $location->getNom() . '-exterieur';
        $location->setExteriorMap($fileHandler->handle($newExterior, null, $prefix, 'lieux', 'map1920'));
      }

      $newIcon = $form->get('icone')->getData();
      if (!empty($newIcon)) {
        $prefix = 'lieu-' . $location->getNom() . '-icone';
        $location->setIcone($fileHandler->handle($newIcon, null, $prefix, 'lieux', 'square192'));
      }

      $this->updateGallery($location, $form, $request, $fileHandler);

      $location->setDescription($nameTagger->tag($location->getDescription()));
      $location->setRegionDesc($nameTagger->tag($location->getRegionDesc()));

      $em->persist($location);
      $em->flush();

      $unlocker->sync($location, $form->get('unlockedBy')->getData());
      $unlocker->syncAccess($location);
      $em->flush();

      $this->addFlash('success', 'Le Lieu a bien été ajouté.');
      $this->warnUnusualParent($location);

      if (!empty($request->query->get('redirect')) && $request->query->get('redirect') == 'location')
        return $this->redirectToRoute('world_location', ['id' => $location->getId()]);

      return $this->redirectToRoute('admin_location');
    }

    return $this->render('back_office/create.html.twig', [
      'entity' => 'location',
      'label' => 'Lieu',
      'article' => 'un',
      'form' => $form->createView()
    ]);
  }

  /**
   * @Route("/admin/location/{id}/edit", name="admin_location_edit")
   * @IsGranted("ROLE_GM")
   */
  public function editLocation(Request $request, Lieu $location, FileHandler $fileHandler, NameTagger $nameTagger, Unlocker $unlocker): Response {

    $location->setDescription($nameTagger->untag($location->getDescription()));
    $location->setRegionDesc($nameTagger->untag($location->getRegionDesc()));

    $form = $this->createForm(AdminLocationType::class, $location);
    $form->get('unlockedBy')->setData($unlocker->charactersOf($location));
    $form->handleRequest($request);

    if($form->isSubmitted() && $form->isValid()) {

      $newImage = $form->get('image')->getData();
      if (!empty($newImage)) {
        $prefix = 'lieu-' . $location->getNom() . '-image';
        $location->setImage($fileHandler->handle($newImage, $location->getImage(), $prefix, 'lieux', 'landscape720'));
      } elseif ($request->request->get('remove_image') === '1' && $location->getImage()) {
        $fileHandler->handle(null, $location->getImage(), null, 'lieux');
        $location->setImage(null);
      }

      $newPlan = $form->get('planMap')->getData();
      if (!empty($newPlan)) {
        $prefix = 'lieu-' . $location->getNom() . '-plan';
        $location->setPlanMap($fileHandler->handle($newPlan, $location->getPlanMap(), $prefix, 'lieux', 'map1920'));
      } elseif ($request->request->get('remove_planMap') === '1' && $location->getPlanMap()) {
        $fileHandler->handle(null, $location->getPlanMap(), null, 'lieux');
        $this->removeMarkers($location, PlanMarker::INTERIOR, $fileHandler);
        $location->setPlanMap(null);
      }

      $newSurroundings = $form->get('surroundingsMap')->getData();
      if (!empty($newSurroundings)) {
        $prefix = 'lieu-' . $location->getNom() . '-alentours';
        $location->setSurroundingsMap($fileHandler->handle($newSurroundings, $location->getSurroundingsMap(), $prefix, 'lieux', 'map1920'));
      } elseif ($request->request->get('remove_surroundingsMap') === '1' && $location->getSurroundingsMap()) {
        $fileHandler->handle(null, $location->getSurroundingsMap(), null, 'lieux');
        $this->removeMarkers($location, PlanMarker::SURROUNDINGS, $fileHandler);
        $location->setSurroundingsMap(null);
      }

      $newExterior = $form->get('exteriorMap')->getData();
      if (!empty($newExterior)) {
        $prefix = 'lieu-' . $location->getNom() . '-exterieur';
        $location->setExteriorMap($fileHandler->handle($newExterior, $location->getExteriorMap(), $prefix, 'lieux', 'map1920'));
      } elseif ($request->request->get('remove_exteriorMap') === '1' && $location->getExteriorMap()) {
        $fileHandler->handle(null, $location->getExteriorMap(), null, 'lieux');
        $this->removeMarkers($location, PlanMarker::EXTERIOR, $fileHandler);
        $location->setExteriorMap(null);
      }

      $newIcon = $form->get('icone')->getData();
      if (!empty($newIcon)) {
        $prefix = 'lieu-' . $location->getNom() . '-icone';
        $location->setIcone($fileHandler->handle($newIcon, $location->getIcone(), $prefix, 'lieux', 'square192'));
      } elseif ($request->request->get('remove_icone') === '1' && $location->getIcone()) {
        $nameTagger->replaceWithDefaultIcon($location);
        $fileHandler->handle(null, $location->getIcone(), null, 'lieux');
        $location->setIcone(null);
      }

      $this->updateGallery($location, $form, $request, $fileHandler);

      $location->setDescription($nameTagger->tag($location->getDescription()));
      $location->setRegionDesc($nameTagger->tag($location->getRegionDesc()));

      $unlocker->sync($location, $form->get('unlockedBy')->getData());
      $unlocker->syncAccess($location);

      $this->getDoctrine()->getManager()->flush();
      $this->addFlash('success', 'Le Lieu a bien été modifié.');
      $this->warnUnusualParent($location);

      if (!empty($request->query->get('redirect')) && $request->query->get('redirect') == 'location')
        return $this->redirectToRoute('world_location', ['id' => $location->getId()]);

      return $this->redirectToRoute('admin_location');
    }

    return $this->renderForm('back_office/edit.html.twig', [
      'location' => $location,
      'marker_forms' => $this->markerForms($location, $request->query->get('redirect')),
      'entity' => 'location',
      'label' => 'Lieu',
      'article' => 'un',
      'form' => $form,
    ]);
  }

  /**
   * @Route("/admin/location/{id}/delete", name="admin_location_delete", methods={"POST"})
   * @IsGranted("ROLE_GM")
   */
  public function deleteLocation(Request $request, Lieu $location, FileHandler $fileHandler, NameTagger $nameTagger, Unlocker $unlocker, DeletionGuard $deletionGuard): Response {

    if ($this->validToken($request, 'delete' . $location->getId())) {

      $refusal = $deletionGuard->refusal($location, $location->getNom());

      if ($refusal !== null) {
        $this->addFlash('danger', $refusal);
        return $this->backToLocation($request, $location);
      }

      $entityManager = $this->getDoctrine()->getManager();

      $fileHandler->handle(null, $location->getImage(), null, 'lieux');
      $fileHandler->handle(null, $location->getPlanMap(), null, 'lieux');
      $fileHandler->handle(null, $location->getSurroundingsMap(), null, 'lieux');
      $fileHandler->handle(null, $location->getExteriorMap(), null, 'lieux');
      foreach ($location->getGallery() as $image) {
        $fileHandler->handle(null, $image, null, 'lieux');
      }
      foreach ($location->getMarkers() as $marker) {
        $fileHandler->handle(null, $marker->getImage(), null, 'lieux');
      }
      $nameTagger->replaceWithDefaultIcon($location);
      $fileHandler->handle(null, $location->getIcone(), null, 'lieux');

      $unlocker->forget($location);
      $entityManager->remove($location);
      $entityManager->flush();
      $this->addFlash('success', 'Le Lieu a bien été supprimé.');

      return $request->query->get('redirect') === 'world'
        ? $this->redirectToRoute('world', ['_fragment' => 'location'])
        : $this->redirectToRoute('admin_location');
    }

    return $this->backToLocation($request, $location);
  }

  private function updateGallery(Lieu $location, FormInterface $form, Request $request, FileHandler $fileHandler): void
  {
    $removed = $request->request->all('remove_gallery');
    $gallery = [];

    foreach ($location->getGallery() as $image) {
      if (in_array($image, $removed, true)) {
        $fileHandler->handle(null, $image, null, 'lieux');
      } else {
        $gallery[] = $image;
      }
    }

    foreach ($form->get('gallery')->getData() ?? [] as $file) {
      $image = $fileHandler->handle($file, null, 'lieu-' . $location->getNom() . '-galerie', 'lieux', 'landscape720');

      if ($image !== null) {
        $gallery[] = $image;
      }
    }

    $location->setGallery($gallery);
  }

  private function warnUnusualParent(Lieu $location): void
  {
    if ($location->hasUnusualParent()) {
      $this->addFlash('warning', sprintf('%s (%s) se trouve dans %s (%s) : ordre inhabituel, vérifiez le lieu parent.', $location->getNom(), $location->getType(), $location->getParent()->getNom(), $location->getParent()->getType()));
    }
  }

  private function backToLocation(Request $request, Lieu $location): Response
  {
    return $request->query->get('redirect') === 'world'
      ? $this->redirectToRoute('world_location', ['id' => $location->getId()])
      : $this->redirectToRoute('admin_location');
  }

  private function removeMarkers(Lieu $location, string $plan, FileHandler $fileHandler): void
  {
    foreach ($location->getMarkersOf($plan) as $marker) {
      $fileHandler->handle(null, $marker->getImage(), null, 'lieux');
    }
    $location->removeMarkersOf($plan);
  }

  private function markerForms(Lieu $location, ?string $redirect): array
  {
    $forms = ['new' => [], 'edit' => []];
    foreach (array_keys(PlanMarker::PLANS) as $plan) {
      $forms['new'][$plan] = $this->markerForm(PlanMarker::nextOn($location, $plan), $this->generateUrl('admin_marker_create', ['location' => $location->getId(), 'plan' => $plan, 'redirect' => $redirect]));
    }
    foreach ($location->getMarkers() as $marker) {
      $forms['edit'][$marker->getId()] = $this->markerForm($marker, $this->generateUrl('admin_marker_edit', ['id' => $marker->getId(), 'redirect' => $redirect]));
    }

    return $forms;
  }

  private function markerForm(PlanMarker $marker, string $action): FormView
  {
    $name = AdminMarkerType::nameFor($marker);

    return $this->container->get('form.factory')
      ->createNamed($name, AdminMarkerType::class, $marker, ['action' => $action, 'form_id' => $name])
      ->createView();
  }
}
