<?php

namespace App\Entity;

use App\Repository\BattleEventRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * @ORM\Entity(repositoryClass=BattleEventRepository::class)
 */
class BattleEvent
{
    public const STARTED = 'started';
    public const PAUSED = 'paused';
    public const RESUMED = 'resumed';
    public const RESET = 'reset';
    public const ENDED = 'ended';
    public const MODE_CHANGED = 'mode-changed';
    public const INITIATIVE_ROLLED = 'initiative-rolled';
    public const STANCE_CHANGED = 'stance-changed';
    public const ATTACK_HIT = 'attack-hit';
    public const ATTACK_MISSED = 'attack-missed';
    public const DAMAGE_DEALT = 'damage-dealt';
    public const KNOCKED_OUT = 'knocked-out';
    public const ROUND_STARTED = 'round-started';
    public const TURN_STARTED = 'turn-started';
    public const VICTORY = 'victory';
    public const CORRECTED = 'corrected';
    public const INITIATIVE_OPENED = 'initiative-opened';
    public const TURN_ENDED = 'turn-ended';
    public const WOUNDS_ADJUSTED = 'wounds-adjusted';
    public const VOID_ADJUSTED = 'void-adjusted';

    /**
     * @ORM\Id
     * @ORM\GeneratedValue
     * @ORM\Column(type="integer")
     */
    private $id;

    /**
     * @ORM\ManyToOne(targetEntity=Battle::class)
     * @ORM\JoinColumn(nullable=false, onDelete="CASCADE")
     */
    private $battle;

    /**
     * @ORM\Column(type="string", length=32)
     */
    private $type;

    /**
     * @ORM\Column(type="json")
     */
    private $payload = [];

    /**
     * @ORM\Column(type="datetime")
     */
    private $createdAt;

    public function __construct(Battle $battle, string $type, array $payload = [])
    {
        $this->battle = $battle;
        $this->type = $type;
        $this->payload = $payload;
        $this->createdAt = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getPayload(): array
    {
        return $this->payload;
    }
}
