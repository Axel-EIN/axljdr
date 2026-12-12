<?php

namespace App\Service;

use App\Entity\Battle;
use App\Entity\Combatant;
use App\Entity\PlayState;
use App\Entity\Stage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;

class BattleEditor
{
    private const FOLDER = 'battles';

    private $entityManager;
    private $fileHandler;
    private $stats;
    private $scenePlayer;
    private $battleEngine;

    public function __construct(EntityManagerInterface $entityManager, FileHandler $fileHandler, CharacterStats $stats, ScenePlayer $scenePlayer, BattleEngine $battleEngine)
    {
        $this->entityManager = $entityManager;
        $this->fileHandler = $fileHandler;
        $this->stats = $stats;
        $this->scenePlayer = $scenePlayer;
        $this->battleEngine = $battleEngine;
    }

    public function prepare(Battle $battle, FormInterface $form): void
    {
        $form->get('sideA')->setData($this->charactersOf($battle, Combatant::SIDE_A));
        $form->get('sideB')->setData($this->charactersOf($battle, Combatant::SIDE_B));
    }

    public function save(Battle $battle, FormInterface $form, array $quick, bool $removeBackground): bool
    {
        if (!$this->syncCombatants($battle, $form)) {
            return false;
        }

        if ($battle->getId() === null) {
            $this->entityManager->persist($battle);
            $this->entityManager->flush();
        } else {
            $this->saveQuickStats($battle, $quick);
        }

        $this->saveBackground($battle, $form, $removeBackground);
        $this->entityManager->flush();

        if ($this->scenePlayer->state()->getBattle() === $battle) {
            $this->scenePlayer->refresh();
        }

        return true;
    }

    public function createFromCast(string $title, array $cast, ?Stage $stage = null): Battle
    {
        $battle = (new Battle())->setTitle(mb_substr($title, 0, Battle::TITLE_MAX_LENGTH))->setStage($stage);

        foreach ($cast as $entry) {
            $side = $entry['side'] === PlayState::LEFT ? Combatant::SIDE_A : Combatant::SIDE_B;
            $battle->addCombatant((new Combatant())->setPersonnage($entry['character'])->setSide($side));
        }

        foreach ([Combatant::SIDE_A, Combatant::SIDE_B] as $side) {
            if (empty($battle->getSide($side))) {
                throw new \DomainException(sprintf('Le camp %s est vide : placez au moins un participant de chaque côté de la scène.', $side));
            }
        }

        $this->battleEngine->assertStartable($battle);

        $this->entityManager->persist($battle);
        $this->entityManager->flush();

        return $battle;
    }

    public function missingStats(Battle $battle): ?string
    {
        foreach ($battle->getCombatants() as $combatant) {
            $message = $this->stats->missingStatsMessage($combatant);

            if ($message !== null) {
                return $message;
            }
        }

        return null;
    }

    public function missingStatsOf(array $battles): array
    {
        $missing = [];

        foreach ($battles as $battle) {
            $warning = $battle->getStatus() === Battle::STATUS_WAITING ? $this->missingStats($battle) : null;

            if ($warning !== null) {
                $missing[$battle->getId()] = $warning;
            }
        }

        return $missing;
    }

    public function delete(Battle $battle): void
    {
        if ($this->scenePlayer->state()->getBattle() === $battle) {
            $this->scenePlayer->leaveBattle();
        }

        $this->fileHandler->handle(null, $battle->getBackground(), null, self::FOLDER);
        $this->entityManager->remove($battle);
        $this->entityManager->flush();
    }

    private function syncCombatants(Battle $battle, FormInterface $form): bool
    {
        $wanted = [];

        foreach ([Combatant::SIDE_A => 'sideA', Combatant::SIDE_B => 'sideB'] as $side => $field) {
            foreach ($form->get($field)->getData() as $character) {
                if (isset($wanted[$character->getId()])) {
                    $form->get('sideB')->addError(new FormError($character->getNomComplet() . ' est dans les deux camps.'));

                    return false;
                }

                $wanted[$character->getId()] = [$character, $side];
            }
        }

        if ($battle->isLive() && $this->sides($wanted) !== $this->sides($this->currentSides($battle))) {
            $form->get('sideA')->addError(new FormError('Réinitialisez le combat avant de changer ses participants.'));

            return false;
        }

        foreach ($battle->getCombatants()->toArray() as $combatant) {
            $id = $combatant->getPersonnage()->getId();

            if (isset($wanted[$id])) {
                $combatant->setSide($wanted[$id][1]);
                unset($wanted[$id]);
            } else {
                $battle->removeCombatant($combatant);
            }
        }

        foreach ($wanted as [$character, $side]) {
            $battle->addCombatant((new Combatant())->setPersonnage($character)->setSide($side));
        }

        return true;
    }

    private function currentSides(Battle $battle): array
    {
        $sides = [];

        foreach ($battle->getCombatants() as $combatant) {
            $sides[$combatant->getPersonnage()->getId()] = [$combatant->getPersonnage(), $combatant->getSide()];
        }

        return $sides;
    }

    private function sides(array $participants): array
    {
        $sides = array_map(fn (array $participant) => $participant[1], $participants);
        ksort($sides);

        return $sides;
    }

    private function saveQuickStats(Battle $battle, array $quick): void
    {
        foreach ($battle->getCombatants() as $combatant) {
            if ($combatant->hasSheet() || !isset($quick[$combatant->getId()])) {
                continue;
            }

            $values = array_filter(array_intersect_key((array) $quick[$combatant->getId()], Combatant::QUICK_STATS), 'is_string');
            $values = array_filter(array_map('trim', $values), 'strlen');
            $combatant->setQuickStats($values ?: null);
        }
    }

    private function saveBackground(Battle $battle, FormInterface $form, bool $remove): void
    {
        $prefix = 'battle-' . $battle->getId() . '-background';
        $battle->setBackground($this->fileHandler->update($form->get('background')->getData(), $battle->getBackground(), $remove, $prefix, self::FOLDER, 'landscape1080'));
    }

    private function charactersOf(Battle $battle, string $side): array
    {
        return array_map(fn (Combatant $combatant) => $combatant->getPersonnage(), $battle->getSide($side));
    }
}
