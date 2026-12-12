<?php

namespace App\Service;

use App\Entity\Battle;
use App\Entity\BattleEvent;
use App\Entity\Combatant;
use App\Entity\Utilisateur;
use App\Repository\BattleEventRepository;
use Symfony\Component\Asset\Packages;

class BattlePresenter
{
    private $engine;
    private $stats;
    private $eventRepository;
    private $packages;
    private $nameTagger;
    private $visibility;

    public function __construct(BattleEngine $engine, CharacterStats $stats, BattleEventRepository $eventRepository, Packages $packages, NameTagger $nameTagger, Visibility $visibility)
    {
        $this->engine = $engine;
        $this->stats = $stats;
        $this->eventRepository = $eventRepository;
        $this->packages = $packages;
        $this->nameTagger = $nameTagger;
        $this->visibility = $visibility;
    }

    public function isVisible(Battle $battle, bool $isGm): bool
    {
        return $isGm || $battle->getStatus() !== Battle::STATUS_WAITING;
    }

    public function state(Battle $battle, ?Utilisateur $viewer, bool $isGm): array
    {
        $current = $this->engine->current($battle);

        return [
            'battle' => [
                'id' => $battle->getId(),
                'title' => $battle->getTitle(),
                'status' => $battle->getStatus(),
                'statusLabel' => $battle->getStatusLabel(),
                'mode' => $battle->getMode(),
                'modeLabel' => $battle->getModeLabel(),
                'round' => $battle->getRound(),
                'winnerSide' => $battle->getWinnerSide(),
                'playMode' => $battle->getPlayMode(),
                'playModeLabel' => $battle->getPlayModeLabel(),
                'phase' => $battle->getPhase(),
                'background' => $this->background($battle),
                'location' => $this->location($battle),
                'inScene' => $battle->getStage() !== null,
            ],
            'currentId' => $current ? $current->getId() : null,
            'lastEventId' => $this->eventRepository->lastId($battle),
            'viewer' => [
                'isGm' => $isGm,
                'playable' => $this->playable($battle, $viewer, $isGm),
            ],
            'stances' => Combatant::STANCE_LABELS,
            'combatants' => array_map(fn (Combatant $combatant) => $this->combatant($combatant), $battle->getCombatants()->toArray()),
        ];
    }

    public function events(array $events): array
    {
        return array_map(fn (BattleEvent $event) => [
            'id' => $event->getId(),
            'type' => $event->getType(),
            'payload' => $event->getPayload(),
        ], $events);
    }

    public function canPlay(Combatant $combatant, ?Utilisateur $viewer, bool $isGm): bool
    {
        if ($isGm) {
            return true;
        }

        $joueur = $combatant->getPersonnage()->getJoueur();

        return $viewer !== null && $joueur !== null && $joueur->getId() === $viewer->getId();
    }

    private function playable(Battle $battle, ?Utilisateur $viewer, bool $isGm): array
    {
        $ids = [];

        foreach ($battle->getCombatants() as $combatant) {
            if ($this->canPlay($combatant, $viewer, $isGm)) {
                $ids[] = $combatant->getId();
            }
        }

        return $ids;
    }

    private function combatant(Combatant $combatant): array
    {
        $personnage = $combatant->getPersonnage();
        $stats = $this->stats->of($combatant);
        $round = $combatant->getBattle()->getRound();
        $joueur = $personnage->getJoueur();

        $attacks = [];
        $formulas = [];
        foreach (array_keys(Combatant::STANCE_LABELS) as $stance) {
            $attacks[$stance] = $this->engine->allowedAttacks($combatant, $stance);
            $formulas[$stance] = $this->engine->attackFormula($combatant, $stance);
        }

        return [
            'id' => $combatant->getId(),
            'side' => $combatant->getSide(),
            'name' => $personnage->getPrenom(),
            'fullName' => $personnage->getNomComplet(),
            'portrait' => $this->packages->getUrl($personnage->getIcone() ?: $this->nameTagger->defaultIcon($personnage)),
            'player' => $joueur ? $joueur->getDisplayName() : null,
            'hasPlayer' => $joueur !== null,
            'isNpc' => !$personnage->getEstPj(),
            'initiative' => $combatant->getInitiative(),
            'effectiveInitiative' => $combatant->getInitiative() === null ? null : $combatant->getEffectiveInitiative($round),
            'stance' => $combatant->getStance(),
            'stanceOpen' => $this->engine->canChangeStance($combatant->getBattle(), $combatant),
            'autoInitiative' => $combatant->hasAutoInitiative(),
            'stanceLabel' => Combatant::STANCE_LABELS[$combatant->getStance()],
            'tn' => $this->engine->targetNumber($combatant),
            'played' => $combatant->isPlayed(),
            'out' => $combatant->isOut(),
            'centered' => $combatant->isCentered($round),
            'woundLevel' => $stats['woundLevel'],
            'wounds' => $stats['wounds'],
            'maxWounds' => $stats['maxWounds'],
            'void' => $stats['rings']['vide'],
            'voidSpent' => $stats['voidSpent'],
            'initiativeFormula' => $stats['initiative'],
            'attacks' => $attacks,
            'attackFormulas' => $formulas,
            'damageFormula' => $stats['damage'],
            'dodgeFormula' => $this->engine->dodgeFormula($combatant),
        ];
    }

    private function background(Battle $battle): ?string
    {
        $scene = $battle->getScene();
        $lieu = $scene ? $scene->getLieu() : null;
        $stage = $battle->getStage();
        $image = $battle->getBackground()
            ?? ($stage ? $stage->getImage() : null)
            ?? ($scene && $this->visibility->isReadable($scene->getEpisodeParent()) ? $scene->getImage() : null)
            ?? ($lieu && $this->visibility->isReadable($lieu) ? $lieu->getImage() : null);

        return $image ? $this->packages->getUrl($image) : null;
    }

    private function location(Battle $battle): ?string
    {
        $stage = $battle->getStage();
        $lieu = $stage && $stage->getLocation() ? $stage->getLocation() : ($battle->getScene() ? $battle->getScene()->getLieu() : null);

        return $lieu && $this->visibility->isListed($lieu) ? $lieu->getNom() : null;
    }
}
