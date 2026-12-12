<?php

namespace App\Controller;

use App\Entity\Battle;
use App\Form\AdminBattleType;
use App\Repository\BattleRepository;
use App\Service\BattleEditor;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class AdminBattleController extends AbstractController
{
    use CsrfTokenTrait;

    private const LABELS = [
        'entity' => 'battle',
        'label' => 'Combat',
        'article' => 'un',
    ];

    /**
     * @Route("/admin/battle", name="admin_battle")
     * @IsGranted("ROLE_GM")
     */
    public function list(BattleRepository $battleRepository): Response
    {
        return $this->render('back_office/list-element.html.twig', self::LABELS + [
            'elements' => $battleRepository->findBy([], ['id' => 'DESC']),
            'element' => 'battle',
            'labels' => 'Combats',
            'gender' => 'M',
            'table_cols' => [
                'title:Titre:bold',
                'statusLabel:Statut',
                'modeLabel:Mode',
                'round:Round:number',
                'scene.titre:Scène',
                'createdAt:Créé le:date',
            ],
        ]);
    }

    /**
     * @Route("/admin/battle/create", name="admin_battle_create")
     * @IsGranted("ROLE_GM")
     */
    public function create(Request $request, BattleEditor $battleEditor): Response
    {
        $battle = new Battle();
        $form = $this->createForm(AdminBattleType::class, $battle);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $battleEditor->save($battle, $form, [], false)) {
            return $this->afterSave($battle, $battleEditor, 'ajouté');
        }

        return $this->renderForm('back_office/create.html.twig', self::LABELS + [
            'form' => $form,
        ]);
    }

    /**
     * @Route("/admin/battle/{id}/edit", name="admin_battle_edit")
     * @IsGranted("ROLE_GM")
     */
    public function edit(Request $request, Battle $battle, BattleEditor $battleEditor): Response
    {
        $form = $this->createForm(AdminBattleType::class, $battle);
        $battleEditor->prepare($battle, $form);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $battleEditor->save($battle, $form, $request->request->all('quick'), $request->request->get('remove_background') === '1')) {
            return $this->afterSave($battle, $battleEditor, 'modifié');
        }

        return $this->renderForm('back_office/edit.html.twig', self::LABELS + [
            'battle' => $battle,
            'form' => $form,
        ]);
    }

    /**
     * @Route("/admin/battle/{id}/delete", name="admin_battle_delete", methods={"POST"})
     * @IsGranted("ROLE_GM")
     */
    public function delete(Request $request, Battle $battle, BattleEditor $battleEditor): Response
    {
        if ($this->validToken($request, 'delete' . $battle->getId())) {
            $battleEditor->delete($battle);
            $this->addFlash('success', 'Le combat a bien été supprimé.');
        }

        return $this->redirectToRoute('admin_battle');
    }

    private function afterSave(Battle $battle, BattleEditor $battleEditor, string $done): Response
    {
        $warning = $battleEditor->missingStats($battle);

        if ($warning !== null) {
            $this->addFlash('warning', $warning);

            return $this->redirectToRoute('admin_battle_edit', ['id' => $battle->getId()]);
        }

        $this->addFlash('success', 'Le combat a bien été ' . $done . '.');

        return $this->redirectToRoute('admin_battle');
    }
}
