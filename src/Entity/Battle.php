<?php

namespace App\Entity;

use App\Repository\BattleRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @ORM\Entity(repositoryClass=BattleRepository::class)
 * @ORM\HasLifecycleCallbacks
 */
class Battle
{
    public const STATUS_WAITING = 'waiting';
    public const STATUS_STARTED = 'started';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_FINISHED = 'finished';

    public const STATUS_LABELS = [
        self::STATUS_WAITING => 'En attente',
        self::STATUS_STARTED => 'En cours',
        self::STATUS_PAUSED => 'En pause',
        self::STATUS_FINISHED => 'Terminé',
    ];

    public const MODE_AUTO = 'auto';
    public const MODE_MANUAL = 'manual';

    public const MODE_LABELS = [
        self::MODE_AUTO => 'Automatique',
        self::MODE_MANUAL => 'Manuel',
    ];

    public const PLAY_QUICK = 'quick';
    public const PLAY_FULL = 'full';

    public const PLAY_LABELS = [
        self::PLAY_QUICK => 'Rapide',
        self::PLAY_FULL => 'Complet',
    ];

    public const PHASE_STANCES = 'stances';
    public const PHASE_INITIATIVE = 'initiative';

    public const WINNER_NONE = 'none';

    public const TITLE_MAX_LENGTH = 255;

    /**
     * @ORM\Id
     * @ORM\GeneratedValue
     * @ORM\Column(type="integer")
     */
    private $id;

    /**
     * @ORM\Column(type="string", length=255)
     * @Assert\NotBlank
     * @Assert\Length(max=Battle::TITLE_MAX_LENGTH)
     */
    private $title;

    /**
     * @ORM\ManyToOne(targetEntity=Scene::class)
     * @ORM\JoinColumn(nullable=true, onDelete="SET NULL")
     */
    private $scene;

    /**
     * @ORM\ManyToOne(targetEntity=Stage::class)
     * @ORM\JoinColumn(nullable=true, onDelete="SET NULL")
     */
    private $stage;

    /**
     * @ORM\Column(type="string", length=255, nullable=true)
     */
    private $background;

    /**
     * @ORM\Column(type="string", length=16, options={"default": "waiting"})
     */
    private $status = self::STATUS_WAITING;

    /**
     * @ORM\Column(type="string", length=16, options={"default": "auto"})
     */
    private $mode = self::MODE_AUTO;

    /**
     * @ORM\Column(type="string", length=16, options={"default": "quick"})
     */
    private $playMode = self::PLAY_QUICK;

    /**
     * @ORM\Column(type="string", length=16, nullable=true)
     */
    private $phase;

    /**
     * @ORM\Column(type="smallint", options={"default": 0})
     */
    private $round = 0;

    /**
     * @ORM\Column(type="string", length=8, nullable=true)
     */
    private $winnerSide;

    /**
     * @ORM\Column(type="datetime")
     */
    private $createdAt;

    /**
     * @ORM\OneToMany(targetEntity=Combatant::class, mappedBy="battle", cascade={"persist"}, orphanRemoval=true)
     * @ORM\OrderBy({"id" = "ASC"})
     */
    private $combatants;

    public function __construct()
    {
        $this->combatants = new ArrayCollection();
    }

    /**
     * @ORM\PrePersist
     */
    public function stampCreatedAt(): void
    {
        if ($this->createdAt === null) {
            $this->createdAt = new \DateTime();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getScene(): ?Scene
    {
        return $this->scene;
    }

    public function setScene(?Scene $scene): self
    {
        $this->scene = $scene;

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

    public function getBackground(): ?string
    {
        return $this->background;
    }

    public function setBackground(?string $background): self
    {
        $this->background = $background;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getStatusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function isLive(): bool
    {
        return in_array($this->status, [self::STATUS_STARTED, self::STATUS_PAUSED], true);
    }

    public function getMode(): string
    {
        return $this->mode;
    }

    public function setMode(string $mode): self
    {
        $this->mode = $mode;

        return $this;
    }

    public function getModeLabel(): string
    {
        return self::MODE_LABELS[$this->mode] ?? $this->mode;
    }

    public function isManual(): bool
    {
        return $this->mode === self::MODE_MANUAL;
    }

    public function getPlayMode(): string
    {
        return $this->playMode;
    }

    public function setPlayMode(string $playMode): self
    {
        $this->playMode = $playMode;

        return $this;
    }

    public function getPlayModeLabel(): string
    {
        return self::PLAY_LABELS[$this->playMode] ?? $this->playMode;
    }

    public function isQuick(): bool
    {
        return $this->playMode === self::PLAY_QUICK;
    }

    public function getPhase(): ?string
    {
        return $this->phase;
    }

    public function setPhase(?string $phase): self
    {
        $this->phase = $phase;

        return $this;
    }

    public function getRound(): int
    {
        return $this->round;
    }

    public function setRound(int $round): self
    {
        $this->round = $round;

        return $this;
    }

    public function getWinnerSide(): ?string
    {
        return $this->winnerSide;
    }

    public function setWinnerSide(?string $winnerSide): self
    {
        $this->winnerSide = $winnerSide;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    /**
     * @return Collection|Combatant[]
     */
    public function getCombatants(): Collection
    {
        return $this->combatants;
    }

    public function addCombatant(Combatant $combatant): self
    {
        if (!$this->combatants->contains($combatant)) {
            $this->combatants[] = $combatant;
            $combatant->setBattle($this);
        }

        return $this;
    }

    public function removeCombatant(Combatant $combatant): self
    {
        $this->combatants->removeElement($combatant);

        return $this;
    }

    public function getSide(string $side): array
    {
        return array_values($this->combatants->filter(function (Combatant $combatant) use ($side) {
            return $combatant->getSide() === $side;
        })->toArray());
    }

    public function getCombatant(int $id): ?Combatant
    {
        foreach ($this->combatants as $combatant) {
            if ($combatant->getId() === $id) {
                return $combatant;
            }
        }

        return null;
    }
}
