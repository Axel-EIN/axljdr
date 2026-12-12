<?php

namespace App\Service;

use App\Entity\Stage;
use App\Repository\StageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormInterface;

class StageEditor
{
    private const FOLDER = 'stages';

    private $stageRepository;
    private $fileHandler;
    private $scenePlayer;
    private $entityManager;

    public function __construct(StageRepository $stageRepository, FileHandler $fileHandler, ScenePlayer $scenePlayer, EntityManagerInterface $entityManager)
    {
        $this->stageRepository = $stageRepository;
        $this->fileHandler = $fileHandler;
        $this->scenePlayer = $scenePlayer;
        $this->entityManager = $entityManager;
    }

    public function save(Stage $stage, FormInterface $form, bool $removeImage): void
    {
        if ($stage->getId() === null) {
            $stage->setPosition($this->stageRepository->nextPosition());
            $this->entityManager->persist($stage);
        }

        $prefix = 'scene-de-jeu-' . bin2hex(random_bytes(8));
        $stage->setImage($this->fileHandler->update($form->get('image')->getData(), $stage->getImage(), $removeImage, $prefix, self::FOLDER, 'landscape1080'));

        $this->entityManager->flush();

        if ($this->scenePlayer->state()->getStage() === $stage) {
            $this->scenePlayer->refresh();
        }
    }

    public function delete(Stage $stage): void
    {
        $this->scenePlayer->forget($stage);
        $this->fileHandler->handle(null, $stage->getImage(), null, self::FOLDER);
        $this->entityManager->remove($stage);
        $this->entityManager->flush();
    }
}
