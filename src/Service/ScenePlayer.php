<?php

namespace App\Service;

use App\Entity\Ambience;
use App\Entity\Battle;
use App\Entity\Lieu;
use App\Entity\Personnage;
use App\Entity\PlanMarker;
use App\Entity\PlayState;
use App\Entity\Stage;
use App\Repository\PersonnageRepository;
use App\Repository\PlayStateRepository;
use Doctrine\ORM\EntityManagerInterface;

class ScenePlayer
{
    public const SHOWN_STAGE_WARNING = "Cette Scène de jeu est montrée : l'écran des joueurs passera en attente.";

    private $playStateRepository;
    private $characterRepository;
    private $currentPlayer;
    private $visibility;
    private $exploration;
    private $unlocker;
    private $entityManager;
    private $battlePresenter;
    private $state;
    private $party;
    private $npcs;

    public function __construct(
        PlayStateRepository $playStateRepository,
        PersonnageRepository $characterRepository,
        CurrentPlayer $currentPlayer,
        Visibility $visibility,
        Exploration $exploration,
        Unlocker $unlocker,
        EntityManagerInterface $entityManager,
        BattlePresenter $battlePresenter
    ) {
        $this->playStateRepository = $playStateRepository;
        $this->characterRepository = $characterRepository;
        $this->currentPlayer = $currentPlayer;
        $this->visibility = $visibility;
        $this->exploration = $exploration;
        $this->unlocker = $unlocker;
        $this->entityManager = $entityManager;
        $this->battlePresenter = $battlePresenter;
    }

    public function state(): PlayState
    {
        return $this->state ??= $this->playStateRepository->current();
    }

    public function party(): array
    {
        return $this->party ??= $this->characterRepository->findLivingPlayers();
    }

    public function npcs(): array
    {
        return $this->npcs ??= $this->characterRepository->findNpcsByName();
    }

    public function asParty(callable $render): mixed
    {
        return $this->currentPlayer->asParty($this->party(), $render);
    }

    public function show(Stage $stage): bool
    {
        return $this->change(function (PlayState $state) use ($stage) {
            $state
                ->setMode(PlayState::STAGE)
                ->setBattle(null)
                ->setStage($stage)
                ->setCharacters($stage->getCharacters())
                ->setLocation($stage->getLocation())
                ->setLevel(null)
                ->setMarker(null)
                ->setTimeOfDay($stage->getTimeOfDay())
                ->setWeather($stage->getWeather());

            if ($state->importsGroup()) {
                $this->addGroupTo($state);
            }
        });
    }

    public function explore(Lieu $location, ?string $level, ?PlanMarker $marker = null): bool
    {
        if ($level === PlayState::MARKER) {
            return $this->showMarker($location, $marker);
        }

        if ($level !== null && !in_array($level, PlayState::LEVELS, true)) {
            throw new \InvalidArgumentException(sprintf('Niveau inconnu : %s.', $level));
        }

        return $this->change(fn (PlayState $state) => $state
            ->setMode(PlayState::EXPLORATION)
            ->setBattle(null)
            ->setLocation($location)
            ->setLevel($level)
            ->setMarker(null));
    }

    public function back(): bool
    {
        $stage = $this->state()->getStage();

        if ($stage === null) {
            return $this->idle();
        }

        return $this->change(fn (PlayState $state) => $state
            ->setMode(PlayState::STAGE)
            ->setLocation($stage->getLocation())
            ->setLevel(null)
            ->setMarker(null));
    }

    public function idle(): bool
    {
        return $this->change(fn (PlayState $state) => $state
            ->setMode(PlayState::IDLE)
            ->setBattle(null)
            ->setPaused(false)
            ->setStage(null)
            ->setCharacters([])
            ->setLocation(null)
            ->setLevel(null)
            ->setMarker(null)
            ->setTimeOfDay(null)
            ->setWeather(null));
    }

    public function showBattle(Battle $battle): bool
    {
        if ($battle->getStatus() === Battle::STATUS_WAITING) {
            throw new \InvalidArgumentException("Lancez le combat avant de le montrer.");
        }

        return $this->change(fn (PlayState $state) => $state->setBattle($battle)->setMarker(null));
    }

    public function leaveBattle(): bool
    {
        return $this->change(fn (PlayState $state) => $state->setBattle(null));
    }

    public function pause(): bool
    {
        if (!$this->state()->isLive()) {
            return false;
        }

        return $this->change(fn (PlayState $state) => $state->setPaused(true));
    }

    public function resume(): bool
    {
        return $this->change(fn (PlayState $state) => $state->setPaused(false));
    }

    public function addCharacter(Personnage $character): bool
    {
        return $this->change(fn (PlayState $state) => $state->addCharacter($character));
    }

    public function addParty(): bool
    {
        return $this->change(function (PlayState $state) {
            foreach ($this->party() as $character) {
                $state->addCharacter($character);
            }
        });
    }

    public function group(): array
    {
        return $this->playersFirst($this->state()->getGroup()->toArray());
    }

    public function playersOutsideGroup(): array
    {
        return $this->outside($this->party(), $this->state()->getGroup()->toArray());
    }

    public function npcsOutsideGroup(): array
    {
        return $this->outside($this->npcs(), $this->state()->getGroup()->toArray());
    }

    public function groupOutsideCast(): array
    {
        return $this->outside($this->group(), $this->state()->getCharacters()->toArray());
    }

    public function playersOutsideCast(): array
    {
        return $this->outside($this->party(), $this->state()->getCharacters()->toArray());
    }

    public function npcsOutsideCast(): array
    {
        return $this->outside($this->npcs(), $this->state()->getCharacters()->toArray());
    }

    public function addToGroup(Personnage $character): bool
    {
        return $this->change(fn (PlayState $state) => $state->addToGroup($character));
    }

    public function addPartyToGroup(): bool
    {
        return $this->change(function (PlayState $state) {
            foreach ($this->party() as $character) {
                $state->addToGroup($character);
            }
        });
    }

    public function removeFromGroup(Personnage $character): bool
    {
        return $this->change(fn (PlayState $state) => $state->removeFromGroup($character));
    }

    public function setImportGroup(bool $importGroup): bool
    {
        return $this->change(fn (PlayState $state) => $state->setImportGroup($importGroup));
    }

    public function importGroup(): bool
    {
        return $this->change(fn (PlayState $state) => $this->addGroupTo($state));
    }

    public function removeCharacter(Personnage $character): bool
    {
        return $this->change(fn (PlayState $state) => $state->removeCharacter($character));
    }

    public function changeLocation(?Lieu $location): bool
    {
        if (!$this->locationChangeable()) {
            throw new \InvalidArgumentException('Montrez une Scène de jeu avant de changer son lieu.');
        }

        return $this->change(fn (PlayState $state) => $state->setLocation($location));
    }

    public function swapSide(Personnage $character): bool
    {
        if (!$this->state()->getCharacters()->contains($character)) {
            throw new \InvalidArgumentException(sprintf('%s ne participe pas à la partie.', $character->getNomComplet()));
        }

        return $this->change(fn (PlayState $state) => $state->swapSide($character));
    }

    public function setAmbience(?string $timeOfDay, ?string $weather): bool
    {
        if ($timeOfDay !== null && !in_array($timeOfDay, Ambience::timeKeys(), true)) {
            throw new \InvalidArgumentException(sprintf('Moment de la journée inconnu : %s.', $timeOfDay));
        }

        if ($weather !== null && !in_array($weather, Ambience::weatherKeys(), true)) {
            throw new \InvalidArgumentException(sprintf('Météo inconnue : %s.', $weather));
        }

        return $this->change(fn (PlayState $state) => $state
            ->setTimeOfDay($timeOfDay)
            ->setWeather($weather));
    }

    public function changeAmbience(string $field, ?string $value): bool
    {
        $state = $this->state();

        if ($field === 'time_of_day') {
            return $this->setAmbience($value, $state->getWeather());
        }

        if ($field === 'weather') {
            return $this->setAmbience($state->getTimeOfDay(), $value);
        }

        throw new \InvalidArgumentException(sprintf('Réglage d\'ambiance inconnu : %s.', $field));
    }

    public function stageOnScreen(): ?Stage
    {
        $state = $this->state();

        return $state->getSceneMode() === PlayState::STAGE ? $state->getStage() : null;
    }

    public function forget(Stage $stage): bool
    {
        if ($this->stageOnScreen() === $stage) {
            return $this->idle();
        }

        if ($this->state()->getStage() !== $stage) {
            return false;
        }

        return $this->change(fn (PlayState $state) => $state->setStage(null));
    }

    public function refresh(): void
    {
        $this->save();
    }

    public function spot(): ?array
    {
        $state = $this->state();
        $location = $state->getLocation();

        if ($state->getMode() !== PlayState::EXPLORATION || $location === null) {
            return null;
        }

        return $this->asParty(function () use ($location, $state) {
            foreach (array_merge([$location], $location->getAncestors()) as $candidate) {
                $levels = $this->visibility->isReadable($candidate) ? $this->levelsOf($candidate) : [];

                if ($levels !== []) {
                    $level = $candidate === $location && in_array($state->getLevel(), $levels, true) ? $state->getLevel() : $levels[0];
                    $marker = $candidate === $location ? $state->getMarker() : null;

                    return ['location' => $candidate, 'level' => $level, 'marker' => $marker !== null && $this->levelShowing($location, $marker) === $level ? $marker : null];
                }
            }

            return null;
        });
    }

    public function cast(): array
    {
        $state = $this->state();

        return array_map(fn (Personnage $character) => [
            'character' => $character,
            'known' => $character->getEstPj() || $this->partySees($character),
            'side' => $state->sideOf($character),
        ], $this->playersFirst($state->getCharacters()->toArray()));
    }

    public function sidesReady(): bool
    {
        $state = $this->state();
        $sides = array_map(fn (Personnage $character) => $state->sideOf($character), $state->getCharacters()->toArray());

        return in_array(PlayState::LEFT, $sides, true) && in_array(PlayState::RIGHT, $sides, true);
    }

    public function quickBattleTitle(): string
    {
        $location = $this->state()->getLocation();

        return $location !== null && $this->partySees($location) ? sprintf('Combat : %s', $location->getNom()) : 'Combat';
    }

    public function partySees($element): bool
    {
        return $this->asParty(fn () => $this->visibility->isReadable($element));
    }

    public function frame(): array
    {
        $state = $this->state();
        $paused = $state->isPaused();
        $battle = $paused || $state->getBattle() === null || $state->getBattle()->getStatus() === Battle::STATUS_WAITING ? null : $state->getBattle();
        $stage = !$paused && $state->getMode() === PlayState::STAGE ? $state->getStage() : null;
        $spot = $paused ? null : $this->spot();
        $mode = $stage === null && $spot === null && $battle === null ? PlayState::IDLE : $state->getMode();
        $ambient = !$paused && ($battle === null || $battle->getStage() !== null);
        $location = $stage !== null || ($battle !== null && $battle->getStage() !== null) ? $state->getLocation() : null;

        return [
            'mode' => $mode,
            'paused' => $paused,
            'battle' => $battle === null ? null : $this->battlePresenter->state($battle, null, false),
            'stage' => $stage,
            'cast' => $stage === null ? [] : array_values(array_filter($this->cast(), fn (array $entry) => $entry['known'])),
            'location' => $location !== null && $this->partySees($location) ? $location : null,
            'spot' => $spot,
            'time_of_day' => $ambient ? $state->getTimeOfDay() : null,
            'weather' => $ambient ? $state->getWeather() : null,
            'version' => $state->getVersion(),
        ];
    }

    public function revealMarker(PlanMarker $marker): bool
    {
        if (!$marker->isGmOnly()) {
            return false;
        }

        $marker->setGmOnly(false);
        $this->save();

        return true;
    }

    public function revealLocation(Lieu $location): bool
    {
        return $this->revealToParty($location);
    }

    public function revealCharacter(Personnage $character): bool
    {
        if ($character->getEstPj()) {
            return false;
        }

        return $this->revealToParty($character);
    }

    private function revealToParty($element): bool
    {
        if ($this->party() === []) {
            return false;
        }

        $hidden = !$this->partySees($element);

        foreach ($this->party() as $character) {
            $this->unlocker->unlock($character, $element);
        }

        if ($hidden) {
            $this->save();
        } else {
            $this->entityManager->flush();
        }

        $this->visibility->clearCache();

        return $hidden;
    }

    public function showableMarkers(Lieu $location): array
    {
        return array_values(array_filter($location->getMarkers()->toArray(), fn (PlanMarker $marker) => $this->levelShowing($location, $marker) !== null));
    }

    private function showMarker(Lieu $location, ?PlanMarker $marker): bool
    {
        $level = $marker === null ? null : $this->levelShowing($location, $marker);

        if ($level === null) {
            throw new \InvalidArgumentException('Le Groupe des joueurs ne voit pas ce marqueur : son écran reste sur le plan.');
        }

        return $this->change(fn (PlayState $state) => $state
            ->setMode(PlayState::EXPLORATION)
            ->setBattle(null)
            ->setLocation($location)
            ->setLevel($level)
            ->setMarker($marker));
    }

    private function levelShowing(Lieu $location, PlanMarker $marker): ?string
    {
        if ($marker->isGmOnly() || empty($marker->getImage())) {
            return null;
        }

        return $this->asParty(function () use ($location, $marker) {
            if (!$this->visibility->isReadable($location)) {
                return null;
            }

            foreach ($this->exploration->levels($location) as $level) {
                if (in_array($marker, $level['markers'], true)) {
                    return $level['key'];
                }
            }

            return null;
        });
    }

    private function levelsOf(Lieu $location): array
    {
        $levels = $this->visibility->mapSpot($location) === null ? [] : [PlayState::MAP];

        return array_merge($levels, array_column($this->exploration->levels($location), 'key'));
    }

    private function locationChangeable(): bool
    {
        $state = $this->state();
        $battle = $state->getBattle();

        if ($battle !== null) {
            return $battle->getStage() !== null && $state->getStage() !== null;
        }

        return $state->getMode() === PlayState::STAGE;
    }

    private function playersFirst(array $characters): array
    {
        usort($characters, fn (Personnage $first, Personnage $second) => (bool) $second->getEstPj() <=> (bool) $first->getEstPj());

        return $characters;
    }

    private function addGroupTo(PlayState $state): void
    {
        foreach ($this->groupOutsideCast() as $character) {
            $state->addCharacter($character);
        }
    }

    private function outside(array $characters, array $excluded): array
    {
        return array_values(array_filter($characters, fn (Personnage $character) => !in_array($character, $excluded, true)));
    }

    private function change(callable $apply): bool
    {
        $state = $this->state();
        $before = $this->fingerprint($state);
        $apply($state);

        if ($this->fingerprint($state) === $before) {
            return false;
        }

        $this->save();

        return true;
    }

    private function save(): void
    {
        $state = $this->state()->touch();
        $this->entityManager->persist($state);
        $this->entityManager->flush();
    }

    private function fingerprint(PlayState $state): array
    {
        return [
            $state->getMode(),
            $state->getBattle(),
            $state->isPaused(),
            $state->getStage(),
            array_map('spl_object_id', $state->getCharacters()->toArray()),
            $state->getSwapped(),
            array_map('spl_object_id', $state->getGroup()->toArray()),
            $state->importsGroup(),
            $state->getLocation(),
            $state->getLevel(),
            $state->getMarker(),
            $state->getTimeOfDay(),
            $state->getWeather(),
        ];
    }
}
