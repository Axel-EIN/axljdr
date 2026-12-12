<?php

namespace App\Controller;

use App\Entity\FichePersonnage;
use App\Entity\Personnage;
use App\Form\PlayerCharacterType;
use App\Form\PlayerSheetType;
use App\Repository\AvantageRepository;
use App\Repository\ChapitreRepository;
use App\Repository\CompetenceRepository;
use App\Repository\EpisodeRepository;
use App\Repository\ObjetRepository;
use App\Repository\PersonnageRepository;
use App\Repository\SaisonRepository;
use App\Repository\SortRepository;
use App\Service\AppearanceRanker;
use App\Service\CharacterMarkdown;
use App\Service\NameTagger;
use App\Service\HistoryRanker;
use App\Service\Locator;
use App\Service\XpRanker;
use App\Service\SheetExport;
use App\Service\SheetReader;
use App\Service\SheetRules;
use App\Service\Visibility;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class CharactersController extends AbstractController
{
    use VisibilityTrait;

    /**
     * @Route("/characters", name="characters")
     */
    public function index(
        Request $request,
        PersonnageRepository $characterRepository,
        SaisonRepository $seasonRepository,
        ChapitreRepository $chapterRepository,
        EpisodeRepository $episodeRepository,
        AppearanceRanker $appearanceRanker,
        Visibility $visibility
    ): Response {
        $seasonId  = null;
        $chapterId = null;
        $episodeId = null;

        if ($request->query->has('season')) {
            $rawSeason = $request->query->get('season');
            $seasonId = $rawSeason !== '' && $rawSeason !== null ? (int) $rawSeason : null;

            if ($request->query->has('chapter')) {
                $rawChapter = $request->query->get('chapter');
                $chapterId = $rawChapter !== '' && $rawChapter !== null ? (int) $rawChapter : null;

                if ($request->query->has('episode')) {
                    $rawEpisode = $request->query->get('episode');
                    $episodeId = $rawEpisode !== '' && $rawEpisode !== null ? (int) $rawEpisode : null;
                }
            }
        }

        if ($chapterId !== null && $seasonId !== null) {
            $chapter = $chapterRepository->find($chapterId);
            if ($chapter === null || $chapter->getSaisonParent()->getId() !== $seasonId) {
                $chapterId = null;
                $episodeId = null;
            }
        }

        if ($episodeId !== null && $chapterId !== null) {
            $episode = $episodeRepository->find($episodeId);
            if ($episode === null || $episode->getChapitreParent()->getId() !== $chapterId || !$visibility->isReadable($episode)) {
                $episodeId = null;
            }
        }

        $pcs  = $appearanceRanker->sort($characterRepository->findAllPJsSorted($seasonId, $chapterId, $episodeId));
        $npcs = $appearanceRanker->sort($characterRepository->findAllPNJsSorted($seasonId, $chapterId, $episodeId));

        $seasons  = $seasonRepository->findBy([], ['numero' => 'ASC']);
        $chapters = $seasonId !== null
            ? $chapterRepository->findBy(['saisonParent' => $seasonId], ['numero' => 'ASC'])
            : [];
        $episodes = $chapterId !== null
            ? $visibility->readableOnly($episodeRepository->findBy(['chapitreParent' => $chapterId], ['numero' => 'ASC']))
            : [];

        $sections = [];
        $sections[0]['entity'] = 'character';
        $sections[0]['label_one'] = "un personnage";
        $sections[0]['titleLight'] = 'Les ';
        $sections[0]['heading_class'] = 'pull-left';
        $sections[0]['titleStrong'] = 'Personnages Joueurs';

        $sections[1]['entity'] = 'character';
        $sections[1]['anchor'] = 'npc';
        $sections[1]['label_one'] = "un personnage";
        $sections[1]['titleLight'] = 'Les ';
        $sections[1]['heading_class'] = 'pull-left';
        $sections[1]['titleStrong'] = 'Personnages Non-Joueurs';

        $header_classname = 'characters';
        $header_up = "Les Héros de l'Aventure";
        $header_down = 'Les Personnages';
        $category = 'characters';

        return $this->render('characters/index.html.twig', [
            'pcs' => $pcs,
            'npcs' => $npcs,
            'sections' => $sections,
            'header_classname' => $header_classname,
            'header_up' => $header_up,
            'header_down' => $header_down,
            'category' => $category,
            'seasons' => $seasons,
            'chapters' => $chapters,
            'episodes' => $episodes,
            'selected_season_id'  => $seasonId,
            'selected_chapter_id' => $chapterId,
            'selected_episode_id' => $episodeId,
        ]);
    }

    /**
     * @Route("/characters/profile/{id}", name="characters_profile")
     */
    public function showProfile(Personnage $character, PersonnageRepository $characterRepository, HistoryRanker $historyRanker, SaisonRepository $seasonRepository, Visibility $visibility, NameTagger $nameTagger, XpRanker $xpRanker, Locator $locator): Response {

        if ($response = $this->accessGuard($visibility, $character, 'character', 'characters')) {
            return $response;
        }

        $otherCharacters = $character->getEstPj()
            ? $characterRepository->findAllPJsExceptOne($character->getId())
            : $characterRepository->findAllPNJsExceptOne($character->getId());
        shuffle($otherCharacters);

        $sheet = $character->getFichePersonnage();
        $creationXp = ($sheet !== null) ? $xpRanker->creation($sheet) : 0;
        $totalXp = $xpRanker->total($character);

        $isOwnCharacter = $this->isOwnCharacter($character);
        $isGm = $this->isGranted('ROLE_GM');
        $canEdit = $isOwnCharacter || $isGm;

        $form = null;
        if ($canEdit) {
            $form = $this->createForm(PlayerCharacterType::class, $character, ['is_gm' => $isGm]);
            $form->get('description')->setData($nameTagger->untag($character->getDescription()));
        }

        return $this->render('characters/character-profile.html.twig', [
            'character' => $character,
            'is_own_character' => $isOwnCharacter,
            'can_edit' => $canEdit,
            'form' => $form?->createView(),
            'developments' => $historyRanker->developmentsFor($character),
            'name' => $character->getNomComplet(),
            'entity' => 'character',
            'category' => 'characters',
            'record' => $character,
            'xp' => $totalXp,
            'creation_xp' => $creationXp,
            'progress' => $xpRanker->rankProgress($totalXp),
            'other_characters' => $otherCharacters,
            'history' => $historyRanker->forCharacter($character),
            'current_season' => $seasonRepository->findCourante()?->getNumero(),
        ] + $locator->map($character));
    }

    /**
     * @Route("/characters/sheet/{id}", name="characters_sheet")
     */
    public function showSheet(FichePersonnage $sheet, CompetenceRepository $skillRepository, AvantageRepository $advantageRepository, ObjetRepository $objectRepository, SortRepository $spellRepository, Visibility $visibility, XpRanker $xpRanker, Packages $packages, SheetReader $sheetReader): Response
    {
        $isOwnCharacter = $this->isOwnCharacter($sheet->getPersonnage());

        if (!$isOwnCharacter && !$this->isGranted('ROLE_GM')) {
            return $this->render('element-hidden.html.twig', [], new Response('', Response::HTTP_NOT_FOUND));
        }

        $xp = $xpRanker->sheet($sheet);

        $skillsJson = [];
        $advantagesJson = [];
        $disadvantagesJson = [];
        $weaponsJson = [];
        $spellsJson = [];
        $objectsJson = [];
        foreach ($visibility->readableOnly($skillRepository->findBy([], ['nom' => 'ASC'])) as $skill) {
            $skillsJson[] = [
                'id' => $skill->getId(),
                'nom' => $skill->getNom(),
                'traitCourt' => $skill->getTraitCourt(),
                'categorie' => $skill->getCategorie(),
                'specialisations' => [
                    $skill->getSpecialisation1(),
                    $skill->getSpecialisation2(),
                    $skill->getSpecialisation3(),
                    $skill->getSpecialisation4(),
                    $skill->getSpecialisation5(),
                    $skill->getSpecialisation6(),
                ],
            ];
        }

        $serialize = function ($advantage) use ($xpRanker, $sheet) {
            return [
                'id'                => $advantage->getId(),
                'nom'               => $advantage->getNom(),
                'description'       => $advantage->getDescription(),
                'summary'           => $advantage->getSummary(),
                'cout'              => $advantage->getCout(),
                'coutEffectif'      => $xpRanker->advantageCost($sheet, $advantage),
                'exclusiveId'       => $advantage->getExclusive()      ? $advantage->getExclusive()->getId()      : null,
            ];
        };
        foreach ($visibility->readableOnly($advantageRepository->findBy(['genre' => 'Avantage'], ['nom' => 'ASC'])) as $advantage) {
            $advantagesJson[] = $serialize($advantage);
        }
        foreach ($visibility->readableOnly($advantageRepository->findBy(['genre' => 'Désavantage'], ['nom' => 'ASC'])) as $advantage) {
            $disadvantagesJson[] = $serialize($advantage);
        }

        $equipped = array_filter([$sheet->getArmeActuelle()?->getId()]);

        foreach ($objectRepository->findBy(['categorie' => 'ARME'], ['nom' => 'ASC']) as $object) {
            if (!$visibility->isReadable($object) && !in_array($object->getId(), $equipped, true)) {
                continue;
            }

            $weaponsJson[] = [
                'id'   => $object->getId(),
                'nom'  => $object->getNom(),
                'vd'   => $object->getVd(),
                'type' => $object->getType(),
            ];
        }

        foreach ($visibility->readableOnly($spellRepository->findBy(['categorie' => 'MAGIE'], ['niveau' => 'ASC', 'nom' => 'ASC'])) as $spell) {
            $spellsJson[] = [
                'id'     => $spell->getId(),
                'nom'    => $spell->getNom(),
                'niveau' => $spell->getNiveau(),
                'anneau' => $spell->getAnneau(),
            ];
        }

        foreach ($visibility->readableOnly($spellRepository->findBy(['categorie' => 'KIHO'], ['niveau' => 'ASC', 'nom' => 'ASC'])) as $spell) {
            $spellsJson[] = [
                'id'     => $spell->getId(),
                'nom'    => $spell->getNom(),
                'niveau' => $spell->getNiveau(),
                'anneau' => 'KIHO_' . $spell->getAnneau(),
            ];
        }

        if ($sheet->getPersonnage()->getEcole()?->hasTattoos()) {
            foreach ($visibility->readableOnly($spellRepository->findBy(['categorie' => 'TATOUAGE'], ['nom' => 'ASC'])) as $spell) {
                $spellsJson[] = [
                    'id'     => $spell->getId(),
                    'nom'    => $spell->getNom(),
                    'niveau' => null,
                    'anneau' => 'TATOUAGE',
                ];
            }
        }

        $owned = array_map(fn ($object) => $object->getId(), $sheet->getInventoryItems()->toArray());

        $objects = array_filter(
            $objectRepository->findBy([], ['nom' => 'ASC']),
            fn ($object) => $visibility->isReadable($object) || in_array($object->getId(), $owned, true)
        );
        $order = array_flip(array_map(fn ($object) => $object->getId(), $sheetReader->sortItems($objects)));

        foreach ($objects as $object) {

            $objectsJson[] = [
                'id' => $object->getId(),
                'nom' => $object->getNom(),
                'categorie' => $object->getCategorie(),
                'type' => $object->getType(),
                'taille' => $object->getTaille(),
                'poids' => $object->getPoids(),
                'vdOuForce' => $object->getVdOuForce(),
                'image' => $object->getImageAffichee() ? $packages->getUrl($object->getImageAffichee()) : null,
                'url' => $visibility->isReadable($object) ? $this->generateUrl('rules_object', ['id' => $object->getId()]) : null,
                'order' => $order[$object->getId()],
            ];
        }

        $bareHandsId = $objectRepository->findBareHands()?->getId();

        return $this->render('characters/character-sheet.html.twig', [
            'sheet'              => $sheet,
            'inventory_items'    => $sheetReader->items($sheet),
            'xp'                 => $xp,
            'rank'               => $xpRanker->rank($xp['total']),
            'is_own_character'   => $isOwnCharacter,
            'skills_json'        => $skillsJson,
            'advantages_json'    => $advantagesJson,
            'disadvantages_json' => $disadvantagesJson,
            'weapons_json'       => $weaponsJson,
            'spells_json'        => $spellsJson,
            'objects_json'       => $objectsJson,
            'bare_hands_id'      => $bareHandsId,
            'category' => 'characters',
            'entity' => 'sheet',
            'record' => $sheet,
            'name' => $sheet->getPersonnage()->getNomComplet(),
        ]);
    }

    /**
     * @Route("/characters/sheet/{id}/pdf", name="characters_sheet_pdf")
     */
    public function exportSheet(FichePersonnage $sheet, SheetExport $sheetExport): Response
    {
        if (!$this->isOwnCharacter($sheet->getPersonnage()) && !$this->isGranted('ROLE_GM')) {
            return $this->render('element-hidden.html.twig', [], new Response('', Response::HTTP_NOT_FOUND));
        }

        $response = new Response($sheetExport->build($sheet));
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $sheetExport->filename($sheet)
        ));

        return $response;
    }

    /**
     * @Route("/characters/profile/{id}/markdown", name="characters_profile_markdown")
     */
    public function exportProfile(Personnage $character, CharacterMarkdown $characterMarkdown): Response
    {
        if (!$this->isGranted('ROLE_GM')) {
            return $this->render('element-hidden.html.twig', [], new Response('', Response::HTTP_NOT_FOUND));
        }

        $response = new Response($characterMarkdown->build($character));
        $response->headers->set('Content-Type', 'text/markdown; charset=UTF-8');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $characterMarkdown->filename($character)
        ));

        return $response;
    }

    /**
     * @Route("/characters/sheet/{id}/edit", name="characters_sheet_edit", methods={"POST"})
     */
    public function editSheet(Request $request, FichePersonnage $sheet, EntityManagerInterface $em, SheetRules $sheetRules): Response
    {
        $isGm = $this->isGranted('ROLE_GM');

        if (!$this->isOwnCharacter($sheet->getPersonnage()) && !$isGm) {
            throw $this->createNotFoundException();
        }

        $before = $sheetRules->snapshot($sheet);
        $form = $this->createForm(PlayerSheetType::class, $sheet);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('danger', "La fiche n'a pas pu être modifiée. " . $this->formErrors($form));

            return $this->redirectToRoute('characters_sheet', ['id' => $sheet->getId()]);
        }

        $violations = $sheetRules->violations($sheet, $before);

        if ($violations && !$isGm) {
            $em->refresh($sheet);
            $this->addFlash('danger', "La fiche n'a pas pu être modifiée. " . implode(' ', $violations));

            return $this->redirectToRoute('characters_sheet', ['id' => $sheet->getId()]);
        }

        $em->flush();
        $this->addFlash('success', 'Votre fiche a bien été modifiée.');

        if ($violations) {
            $this->addFlash('warning', 'Fiche enregistrée malgré des règles non respectées. ' . implode(' ', $violations));
        }

        return $this->redirectToRoute('characters_sheet', ['id' => $sheet->getId()]);
    }

    /**
     * @Route("/characters/profile/{id}/edit", name="characters_profile_edit", methods={"POST"})
     */
    public function editProfile(Request $request, Personnage $character, EntityManagerInterface $em, NameTagger $nameTagger): Response
    {
        $isGm = $this->isGranted('ROLE_GM');

        if (!$this->isOwnCharacter($character) && !$isGm) {
            throw $this->createNotFoundException();
        }

        $previousDescription = $character->getDescription();
        $form = $this->createForm(PlayerCharacterType::class, $character, ['is_gm' => $isGm]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($isGm) {
                $character->setDescription($nameTagger->tagDescription($character, $character->getDescription(), $previousDescription));
            } else {
                $character->setDescription($nameTagger->retag($this->withoutHtml($character->getDescription()), $previousDescription));
                $character->setPlayerNotes($this->withoutHtml($character->getPlayerNotes()));
                $character->setCitation($this->withoutHtml($character->getCitation()));
            }

            $em->flush();
            $this->addFlash('success', 'Le profil a bien été modifié.');
        } else {
            $this->addFlash('danger', "Le profil n'a pas pu être modifié : données invalides.");
        }

        return $this->redirectToRoute('characters_profile', ['id' => $character->getId()]);
    }

    private function formErrors(FormInterface $form): string
    {
        $messages = [];

        foreach ($form->getErrors(true) as $error) {
            $label = $error->getOrigin()?->getConfig()->getOption('label');
            $messages[] = $label ? $label . ' : ' . $error->getMessage() : $error->getMessage();
        }

        return $messages ? implode(' ', $messages) : 'Données invalides.';
    }

    private function withoutHtml(?string $text): ?string
    {
        return $text === null ? null : strip_tags($text);
    }

    private function isOwnCharacter(Personnage $character): bool
    {
        $user = $this->getUser();

        return $user !== null
            && $character->getJoueur() !== null
            && $character->getJoueur()->getId() == $user->getId();
    }
}
