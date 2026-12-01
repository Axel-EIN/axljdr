<?php

namespace App\Entity;

use App\Repository\PlanMarkerRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @ORM\Entity(repositoryClass=PlanMarkerRepository::class)
 */
class PlanMarker
{
  public const INTERIOR = 'interior';
  public const SURROUNDINGS = 'surroundings';
  public const PLANS = [
    self::INTERIOR => 'Plan',
    self::SURROUNDINGS => 'Alentours',
  ];

  /**
   * @ORM\Id
   * @ORM\GeneratedValue
   * @ORM\Column(type="integer")
   */
  private $id;

  /**
   * @ORM\ManyToOne(targetEntity=Lieu::class, inversedBy="markers")
   * @ORM\JoinColumn(nullable=false, onDelete="CASCADE")
   */
  private $location;

  /**
   * @ORM\Column(type="string", length=20)
   * @Assert\Choice(choices={"interior", "surroundings"})
   */
  private $plan = self::INTERIOR;

  /**
   * @ORM\Column(type="decimal", precision=5, scale=2)
   * @Assert\NotNull
   * @Assert\Range(min=0, max=100)
   */
  private $x;

  /**
   * @ORM\Column(type="decimal", precision=5, scale=2)
   * @Assert\NotNull
   * @Assert\Range(min=0, max=100)
   */
  private $y;

  /**
   * @ORM\Column(type="string", length=8, nullable=true)
   * @Assert\Length(max=8)
   */
  private $label;

  /**
   * @ORM\Column(type="string", length=255)
   * @Assert\NotBlank
   */
  private $title;

  /**
   * @ORM\Column(type="text", nullable=true)
   */
  private $text;

  /**
   * @ORM\ManyToOne(targetEntity=Lieu::class)
   * @ORM\JoinColumn(onDelete="SET NULL")
   */
  private $target;

  /**
   * @ORM\Column(type="integer")
   */
  private $position = 0;

  public function getId(): ?int
  {
    return $this->id;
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

  public function getPlan(): string
  {
    return $this->plan;
  }

  public function setPlan(string $plan): self
  {
    $this->plan = $plan;

    return $this;
  }

  public function getX(): ?string
  {
    return $this->x;
  }

  public function setX(?string $x): self
  {
    $this->x = $x;

    return $this;
  }

  public function getY(): ?string
  {
    return $this->y;
  }

  public function setY(?string $y): self
  {
    $this->y = $y;

    return $this;
  }

  public function getLabel(): ?string
  {
    return $this->label;
  }

  public function setLabel(?string $label): self
  {
    $this->label = $label;

    return $this;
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

  public function getText(): ?string
  {
    return $this->text;
  }

  public function setText(?string $text): self
  {
    $this->text = $text;

    return $this;
  }

  public function getTarget(): ?Lieu
  {
    return $this->target;
  }

  public function setTarget(?Lieu $target): self
  {
    $this->target = $target;

    return $this;
  }

  public function getPosition(): int
  {
    return $this->position;
  }

  public function setPosition(?int $position): self
  {
    $this->position = $position ?? 0;

    return $this;
  }
}
