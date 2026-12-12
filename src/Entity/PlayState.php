<?php

namespace App\Entity;

use App\Repository\PlayStateRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * @ORM\Entity(repositoryClass=PlayStateRepository::class)
 */
class PlayState
{
    public const IDLE = 'idle';
    public const STAGE = 'stage';
    public const EXPLORATION = 'exploration';
    public const BATTLE = 'battle';

    public const LEFT = 'left';
    public const RIGHT = 'right';

    public const MAP = 'map';
    public const MARKER = 'marker';

    public const LEVELS = [self::MAP, PlanMarker::SURROUNDINGS, PlanMarker::EXTERIOR, PlanMarker::INTERIOR];

    public const LEVEL_LABELS = PlanMarker::PLANS + [self::MAP => 'Empire'];

    /**
     * @ORM\Id
     * @ORM\GeneratedValue
     * @ORM\Column(type="integer")
     */
    private $id;

    /**
     * @ORM\Column(type="string", length=16, options={"default": "idle"})
     */
    private $mode = self::IDLE;

    /**
     * @ORM\ManyToOne(targetEntity=Stage::class)
     * @ORM\JoinColumn(onDelete="SET NULL")
     */
    private $stage;

    /**
     * @ORM\ManyToOne(targetEntity=Battle::class)
     * @ORM\JoinColumn(onDelete="SET NULL")
     */
    private $battle;

    /**
     * @ORM\ManyToOne(targetEntity=Lieu::class)
     * @ORM\JoinColumn(onDelete="SET NULL")
     */
    private $location;

    /**
     * @ORM\Column(type="string", length=16, nullable=true)
     */
    private $level;

    /**
     * @ORM\ManyToOne(targetEntity=PlanMarker::class)
     * @ORM\JoinColumn(onDelete="SET NULL")
     */
    private $marker;

    /**
     * @ORM\Column(type="string", length=16, nullable=true)
     */
    private $timeOfDay;

    /**
     * @ORM\Column(type="string", length=16, nullable=true)
     */
    private $weather;

    /**
     * @ORM\Column(type="boolean", options={"default": false})
     */
    private $paused = false;

    /**
     * @ORM\ManyToMany(targetEntity=Personnage::class)
     * @ORM\JoinTable(name="play_state_character")
     * @ORM\OrderBy({"nom" = "ASC", "prenom" = "ASC"})
     */
    private $characters;

    /**
     * @ORM\Column(type="json", nullable=true)
     */
    private $swappedCharacters;

    /**
     * @ORM\ManyToMany(targetEntity=Personnage::class)
     * @ORM\JoinTable(name="play_state_group")
     * @ORM\OrderBy({"nom" = "ASC", "prenom" = "ASC"})
     */
    private $group;

    /**
     * @ORM\Column(type="boolean", options={"default": true})
     */
    private $importGroup = true;

    /**
     * @ORM\Column(type="integer", options={"default": 0})
     */
    private $version = 0;

    /**
     * @ORM\Column(type="datetime")
     */
    private $updatedAt;

    public function __construct()
    {
        $this->characters = new ArrayCollection();
        $this->group = new ArrayCollection();
        $this->updatedAt = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMode(): string
    {
        return $this->battle === null ? $this->mode : self::BATTLE;
    }

    public function getSceneMode(): string
    {
        return $this->mode;
    }

    public function setMode(string $mode): self
    {
        $this->mode = $mode;

        return $this;
    }

    public function getStage(): ?Stage
    {
        return $this->stage;
    }

    public function setStage(?Stage $stage): self
    {
        $this->stage = $stage;

        return $this;
    }

    public function getBattle(): ?Battle
    {
        return $this->battle;
    }

    public function setBattle(?Battle $battle): self
    {
        $this->battle = $battle;

        return $this;
    }

    public function getLocation(): ?Lieu
    {
        return $this->location;
    }

    public function setLocation(?Lieu $location): self
    {
        $this->location = $location;

        return $this;
    }

    public function getLevel(): ?string
    {
        return $this->level;
    }

    public function setLevel(?string $level): self
    {
        $this->level = $level;

        return $this;
    }

    public function getMarker(): ?PlanMarker
    {
        return $this->marker;
    }

    public function setMarker(?PlanMarker $marker): self
    {
        $this->marker = $marker;

        return $this;
    }

    public function getTimeOfDay(): ?string
    {
        return $this->timeOfDay;
    }

    public function setTimeOfDay(?string $timeOfDay): self
    {
        $this->timeOfDay = $timeOfDay;

        return $this;
    }

    public function getWeather(): ?string
    {
        return $this->weather;
    }

    public function setWeather(?string $weather): self
    {
        $this->weather = $weather;

        return $this;
    }

    public function isPaused(): bool
    {
        return $this->paused;
    }

    public function setPaused(bool $paused): self
    {
        $this->paused = $paused;

        return $this;
    }

    public function getCharacters(): Collection
    {
        return $this->characters;
    }

    public function addCharacter(Personnage $character): self
    {
        if (!$this->characters->contains($character)) {
            $this->characters[] = $character;
        }

        return $this;
    }

    public function removeCharacter(Personnage $character): self
    {
        $this->characters->removeElement($character);
        $this->swappedCharacters = array_values(array_diff($this->getSwapped(), [$character->getId()])) ?: null;

        return $this;
    }

    public function setCharacters(iterable $characters): self
    {
        $this->characters->clear();
        $this->swappedCharacters = null;

        foreach ($characters as $character) {
            $this->addCharacter($character);
        }

        return $this;
    }

    public function getGroup(): Collection
    {
        return $this->group;
    }

    public function addToGroup(Personnage $character): self
    {
        if (!$this->group->contains($character)) {
            $this->group[] = $character;
        }

        return $this;
    }

    public function removeFromGroup(Personnage $character): self
    {
        $this->group->removeElement($character);

        return $this;
    }

    public function importsGroup(): bool
    {
        return $this->importGroup;
    }

    public function setImportGroup(bool $importGroup): self
    {
        $this->importGroup = $importGroup;

        return $this;
    }

    public function getSwapped(): array
    {
        return $this->swappedCharacters ?? [];
    }

    public function swapSide(Personnage $character): self
    {
        $swapped = $this->getSwapped();
        $this->swappedCharacters = in_array($character->getId(), $swapped, true)
            ? array_values(array_diff($swapped, [$character->getId()])) ?: null
            : [...$swapped, $character->getId()];

        return $this;
    }

    public function sideOf(Personnage $character): string
    {
        return (bool) $character->getEstPj() !== in_array($character->getId(), $this->getSwapped(), true) ? self::LEFT : self::RIGHT;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function touch(): self
    {
        $this->version++;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function isLive(): bool
    {
        return self::isLiveMode($this->mode, $this->battle !== null);
    }

    public static function isLiveMode(string $sceneMode, bool $showsBattle): bool
    {
        return $showsBattle || $sceneMode !== self::IDLE;
    }
}
