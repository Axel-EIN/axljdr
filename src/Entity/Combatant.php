<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * @ORM\Entity
 */
class Combatant
{
    public const SIDE_A = 'A';
    public const SIDE_B = 'B';

    public const STANCE_ATTACK = 'attack';
    public const STANCE_ASSAULT = 'assault';
    public const STANCE_DEFENSE = 'defense';
    public const STANCE_DODGE = 'dodge';
    public const STANCE_CENTER = 'center';

    public const STANCE_LABELS = [
        self::STANCE_ATTACK => 'Attaque',
        self::STANCE_ASSAULT => 'Assaut',
        self::STANCE_DEFENSE => 'Défense',
        self::STANCE_DODGE => 'Esquive totale',
        self::STANCE_CENTER => 'Centre',
    ];

    public const CENTER_INITIATIVE = 10;

    public const QUICK_STATS = [
        'nd' => 'ND',
        'initiative' => 'Initiative (XgY)',
        'attack' => 'Attaque (XgY)',
        'damage' => 'Dégâts (XgY)',
        'reduction' => 'Réduction',
        'terre' => 'Terre',
        'air' => 'Air',
        'reflexes' => 'Réflexes',
        'defense' => 'Rang de Défense',
        'vide' => 'Vide',
    ];

    /**
     * @ORM\Id
     * @ORM\GeneratedValue
     * @ORM\Column(type="integer")
     */
    private $id;

    /**
     * @ORM\ManyToOne(targetEntity=Battle::class, inversedBy="combatants")
     * @ORM\JoinColumn(nullable=false, onDelete="CASCADE")
     */
    private $battle;

    /**
     * @ORM\ManyToOne(targetEntity=Personnage::class)
     * @ORM\JoinColumn(nullable=false, onDelete="CASCADE")
     */
    private $personnage;

    /**
     * @ORM\Column(type="string", length=1)
     */
    private $side;

    /**
     * @ORM\Column(type="smallint", nullable=true)
     */
    private $initiative;

    /**
     * @ORM\Column(type="string", length=16, options={"default": "attack"})
     */
    private $stance = self::STANCE_ATTACK;

    /**
     * @ORM\Column(type="smallint", nullable=true)
     */
    private $stanceTn;

    /**
     * @ORM\Column(type="boolean", options={"default": false})
     */
    private $played = false;

    /**
     * @ORM\Column(name="is_out", type="boolean", options={"default": false})
     */
    private $out = false;

    /**
     * @ORM\Column(type="smallint", nullable=true)
     */
    private $centerRound;

    /**
     * @ORM\Column(type="json", nullable=true)
     */
    private $quickStats;

    /**
     * @ORM\Column(type="integer", options={"default": 0})
     */
    private $quickWounds = 0;

    /**
     * @ORM\Column(type="integer", options={"default": 0})
     */
    private $quickVoidSpent = 0;

    /**
     * @ORM\Column(type="boolean", options={"default": false})
     */
    private $autoInitiative = false;

    public function getId(): ?int
    {
        return $this->id;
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

    public function getPersonnage(): ?Personnage
    {
        return $this->personnage;
    }

    public function setPersonnage(Personnage $personnage): self
    {
        $this->personnage = $personnage;

        return $this;
    }

    public function getSide(): ?string
    {
        return $this->side;
    }

    public function setSide(string $side): self
    {
        $this->side = $side;

        return $this;
    }

    public function getInitiative(): ?int
    {
        return $this->initiative;
    }

    public function setInitiative(?int $initiative): self
    {
        $this->initiative = $initiative;

        return $this;
    }

    public function getStance(): string
    {
        return $this->stance;
    }

    public function setStance(string $stance): self
    {
        $this->stance = $stance;

        return $this;
    }

    public function getStanceTn(): ?int
    {
        return $this->stanceTn;
    }

    public function setStanceTn(?int $stanceTn): self
    {
        $this->stanceTn = $stanceTn;

        return $this;
    }

    public function isPlayed(): bool
    {
        return $this->played;
    }

    public function setPlayed(bool $played): self
    {
        $this->played = $played;

        return $this;
    }

    public function isOut(): bool
    {
        return $this->out;
    }

    public function setOut(bool $out): self
    {
        $this->out = $out;

        return $this;
    }

    public function getCenterRound(): ?int
    {
        return $this->centerRound;
    }

    public function setCenterRound(?int $centerRound): self
    {
        $this->centerRound = $centerRound;

        return $this;
    }

    public function isCentered(int $round): bool
    {
        return $this->centerRound === $round;
    }

    public function getQuickStats(): ?array
    {
        return $this->quickStats;
    }

    public function setQuickStats(?array $quickStats): self
    {
        $this->quickStats = $quickStats;

        return $this;
    }

    public function hasSheet(): bool
    {
        return $this->personnage !== null && $this->personnage->getFichePersonnage() !== null;
    }

    public function getWounds(): int
    {
        return $this->hasSheet() ? $this->personnage->getFichePersonnage()->getWoundsTaken() : $this->quickWounds;
    }

    public function setWounds(int $wounds): self
    {
        if ($this->hasSheet()) {
            $this->personnage->getFichePersonnage()->setWoundsTaken($wounds);
        } else {
            $this->quickWounds = max(0, $wounds);
        }

        return $this;
    }

    public function getVoidSpent(): int
    {
        return $this->hasSheet() ? $this->personnage->getFichePersonnage()->getVoidSpent() : $this->quickVoidSpent;
    }

    public function setVoidSpent(int $voidSpent): self
    {
        if ($this->hasSheet()) {
            $this->personnage->getFichePersonnage()->setVoidSpent($voidSpent);
        } else {
            $this->quickVoidSpent = max(0, $voidSpent);
        }

        return $this;
    }

    public function hasAutoInitiative(): bool
    {
        return $this->autoInitiative;
    }

    public function setAutoInitiative(bool $autoInitiative): self
    {
        $this->autoInitiative = $autoInitiative;

        return $this;
    }

    public function getEffectiveInitiative(int $round): int
    {
        return (int) $this->initiative + ($this->isCentered($round) ? self::CENTER_INITIATIVE : 0);
    }
}
