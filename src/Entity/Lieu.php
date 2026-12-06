<?php

namespace App\Entity;

use App\Repository\LieuRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Doctrine\ORM\Mapping as ORM;

/**
 * @ORM\Entity(repositoryClass=LieuRepository::class)
 * @ORM\HasLifecycleCallbacks
 */
class Lieu
{
  use PublishableTrait;

  public const TYPE_ICONS = [
    'Cité' => 'fa-solid fa-landmark',
    'Ville' => 'fa-solid fa-archway',
    'Village' => 'fa-solid fa-house-chimney',
    'Palais Fortifié' => 'fa-solid fa-gopuram',
    'Forteresse' => 'fa-brands fa-fort-awesome',
    'Donjon' => 'fa-solid fa-dungeon',
    'Palais' => 'fa-solid fa-vihara',
    'Temple' => 'fa-solid fa-torii-gate',
    'Région' => 'fa-solid fa-mountain-sun',
    'Royaume Spirituel' => 'fa-solid fa-yin-yang',
    'Structure' => 'fa-solid fa-monument',
  ];

  public const CITY_TYPES = ['Cité', 'Ville'];

  public const DEFAULT_TYPE_ICON = 'fa-solid fa-location-dot';

  public const OTHER_CLAN_GROUP = 'Autres';

  public const CLAN_GROUPS = [
    'Cités, Villes & Villages' => ['icon' => self::TYPE_ICONS['Cité'], 'types' => ['Cité', 'Ville', 'Village']],
    'Palais Fortifiés' => ['icon' => self::TYPE_ICONS['Palais Fortifié'], 'types' => ['Palais Fortifié']],
    'Palais' => ['icon' => self::TYPE_ICONS['Palais'], 'types' => ['Palais']],
    'Forteresses' => ['icon' => self::TYPE_ICONS['Forteresse'], 'types' => ['Forteresse']],
    self::OTHER_CLAN_GROUP => ['icon' => self::DEFAULT_TYPE_ICON, 'types' => []],
  ];

  public const LEVELS = [
    'Région' => 1,
    'Royaume Spirituel' => 1,
    'Cité' => 2,
    'Ville' => 2,
    'Village' => 2,
    'Palais Fortifié' => 3,
    'Forteresse' => 3,
    'Donjon' => 3,
    'Palais' => 3,
    'Temple' => 3,
    'Structure' => 3,
  ];

  /**
   * @ORM\Id
   * @ORM\GeneratedValue
   * @ORM\Column(type="integer")
   */
  private $id;

  /**
   * @ORM\Column(type="string", length=255)
   */
  private $nom;

  /**
   * @ORM\Column(type="string", length=255, nullable=true)
   */
  private $image;

  /**
   * @ORM\Column(type="json", nullable=true)
   */
  private $gallery = [];

  /**
   * @ORM\Column(type="string", length=255, nullable=true)
   */
  private $planMap;

  /**
   * @ORM\Column(type="text", nullable=true)
   */
  private $description;

  /**
   * @ORM\ManyToOne(targetEntity=Clan::class, inversedBy="lieux")
   */
  private $clan;

  /**
   * @ORM\Column(type="decimal", precision=5, scale=2, nullable=true)
   * @Assert\Range(min=1, max=99)
   */
  private $locX;

  /**
   * @ORM\Column(type="decimal", precision=5, scale=2, nullable=true)
   * @Assert\Range(min=1, max=99)
   */
  private $locY;

  /**
   * @ORM\Column(type="decimal", precision=3, scale=2, nullable=true)
   * @Assert\Range(min=0.25, max=2)
   */
  private $zoom;

  /**
   * @ORM\Column(type="string", length=255, nullable=true)
   */
  private $surnom;

  /**
   * @ORM\Column(type="string", length=255, nullable=true)
   */
  private $icone;

  /**
   * @ORM\Column(type="text", nullable=true)
   */
  private $planDesc;

  /**
   * @ORM\OneToMany(targetEntity=Scene::class, mappedBy="lieu")
   */
  private $scenes;

  /**
   * @ORM\Column(type="string", length=255, nullable=true)
   */
  private $type;

  /**
   * @ORM\Column(type="integer", nullable=true)
   */
  private $population;

  /**
   * @ORM\Column(type="text", nullable=true)
   */
  private $regionDesc;

  /**
   * @ORM\ManyToOne(targetEntity=Lieu::class, inversedBy="children")
   * @ORM\JoinColumn(onDelete="SET NULL")
   */
  private $parent;

  /**
   * @ORM\OneToMany(targetEntity=Lieu::class, mappedBy="parent")
   * @ORM\OrderBy({"nom" = "ASC"})
   */
  private $children;

  /**
   * @ORM\Column(type="string", length=255, nullable=true)
   */
  private $surroundingsMap;

  /**
   * @ORM\Column(type="text", nullable=true)
   */
  private $surroundingsDesc;

  /**
   * @ORM\Column(type="string", length=255, nullable=true)
   */
  private $exteriorMap;

  /**
   * @ORM\Column(type="text", nullable=true)
   */
  private $exteriorDesc;

  /**
   * @ORM\Column(type="boolean", options={"default": true})
   */
  private $surroundingsFit = true;

  /**
   * @ORM\Column(type="boolean", options={"default": false})
   */
  private $surroundingsZoomable = false;

  /**
   * @ORM\Column(type="boolean", options={"default": true})
   */
  private $exteriorFit = true;

  /**
   * @ORM\Column(type="boolean", options={"default": false})
   */
  private $exteriorZoomable = false;

  /**
   * @ORM\Column(type="boolean", options={"default": true})
   */
  private $planFit = true;

  /**
   * @ORM\Column(type="boolean", options={"default": false})
   */
  private $planZoomable = false;

  /**
   * @ORM\OneToMany(targetEntity=PlanMarker::class, mappedBy="location", orphanRemoval=true)
   * @ORM\OrderBy({"position" = "ASC", "id" = "ASC"})
   */
  private $markers;

  public function __construct()
  {
    $this->scenes = new ArrayCollection();
    $this->children = new ArrayCollection();
    $this->markers = new ArrayCollection();
  }

  public function getId(): ?int
  {
    return $this->id;
  }

  public function getNom(): ?string
  {
    return $this->nom;
  }

  public function setNom(string $nom): self
  {
    $this->nom = $nom;

    return $this;
  }

  public function getImage(): ?string
  {
    return $this->image;
  }

  public function setImage(?string $image): self
  {
    $this->image = $image;

    return $this;
  }

  public function getGallery(): array
  {
    return $this->gallery ?? [];
  }

  public function setGallery(array $gallery): self
  {
    $this->gallery = array_values($gallery);

    return $this;
  }

  public function getSlides(): array
  {
    return array_values(array_filter(array_merge([$this->image], $this->getGallery())));
  }

  public function getPlanMap(): ?string
  {
    return $this->planMap;
  }

  public function setPlanMap(?string $planMap): self
  {
    $this->planMap = $planMap;

    return $this;
  }

  public function getDescription(): ?string
  {
    return $this->description;
  }

  public function setDescription(?string $description): self
  {
    $this->description = $description;

    return $this;
  }

  public function getClan(): ?Clan
  {
    return $this->clan;
  }

  public function setClan(?Clan $clan): self
  {
    $this->clan = $clan;

    return $this;
  }

  public function getLocX(): ?string
  {
    return $this->locX;
  }

  public function setLocX(?string $locX): self
  {
    $this->locX = $locX;

    return $this;
  }

  public function getLocY(): ?string
  {
    return $this->locY;
  }

  public function isPlaced(): bool
  {
    return $this->locX !== null && $this->locY !== null;
  }

  public function setLocY(?string $locY): self
  {
    $this->locY = $locY;

    return $this;
  }

  public function getZoom(): ?string
  {
    return $this->zoom;
  }

  public function setZoom(?string $zoom): self
  {
    $this->zoom = $zoom;

    return $this;
  }

  public function getSurnom(): ?string
  {
    return $this->surnom;
  }

  public function setSurnom(?string $surnom): self
  {
    $this->surnom = $surnom;

    return $this;
  }

  public function getIcone(): ?string
  {
    return $this->icone;
  }

  public function setIcone(?string $icone): self
  {
    $this->icone = $icone;

    return $this;
  }

  public function getPlanDesc(): ?string
  {
    return $this->planDesc;
  }

  public function setPlanDesc(?string $planDesc): self
  {
    $this->planDesc = $planDesc;

    return $this;
  }

  /**
   * @return Collection<int, Scene>
   */
  public function getScenes(): Collection
  {
    return $this->scenes;
  }

  public function addScene(Scene $scene): self
  {
    if (!$this->scenes->contains($scene)) {
      $this->scenes[] = $scene;
      $scene->setLieu($this);
    }

    return $this;
  }

  public function removeScene(Scene $scene): self
  {
    if ($this->scenes->removeElement($scene)) {
      if ($scene->getLieu() === $this) {
        $scene->setLieu(null);
      }
    }

    return $this;
  }

  public function getType(): ?string
  {
    return $this->type;
  }

  public function setType(?string $type): self
  {
    $this->type = $type;

    return $this;
  }

  public function getTypeIcon(): ?string
  {
    return self::TYPE_ICONS[$this->type] ?? null;
  }

  public function isCity(): bool
  {
    return in_array($this->type, self::CITY_TYPES, true);
  }

  public function getClanGroup(): string
  {
    foreach (self::CLAN_GROUPS as $title => $group) {
      if (in_array($this->type, $group['types'], true)) {
        return $title;
      }
    }

    return self::OTHER_CLAN_GROUP;
  }

  public function getPopulation(): ?int
  {
    return $this->population;
  }

  public function setPopulation(?int $population): self
  {
    $this->population = $population;

    return $this;
  }

  public function getRegionDesc(): ?string
  {
    return $this->regionDesc;
  }

  public function setRegionDesc(?string $regionDesc): self
  {
    $this->regionDesc = $regionDesc;

    return $this;
  }

  public function getParent(): ?self
  {
    return $this->parent;
  }

  public function setParent(?self $parent): self
  {
    $this->parent = $parent;

    return $this;
  }

  /**
   * @return Collection<int, Lieu>
   */
  public function getChildren(): Collection
  {
    return $this->children;
  }

  /**
   * @return Lieu[]
   */
  public function getAncestors(): array
  {
    $ancestors = [];
    $seen = [spl_object_id($this) => true];
    $current = $this->parent;

    while ($current !== null && !isset($seen[spl_object_id($current)])) {
      $seen[spl_object_id($current)] = true;
      $ancestors[] = $current;
      $current = $current->getParent();
    }

    return $ancestors;
  }

  public function getPlacedAncestor(): ?self
  {
    if ($this->isPlaced()) {
      return $this;
    }

    foreach ($this->getAncestors() as $ancestor) {
      if ($ancestor->isPlaced()) {
        return $ancestor;
      }
    }

    return null;
  }

  public function getLevel(): ?int
  {
    return self::LEVELS[$this->type] ?? null;
  }

  public function hasUnusualParent(): bool
  {
    $level = $this->getLevel();
    $parentLevel = $this->parent?->getLevel();

    return $level !== null && $parentLevel !== null && $parentLevel >= $level;
  }

  /**
   * @Assert\Callback
   */
  public function validateParent(ExecutionContextInterface $context): void
  {
    if ($this->parent === null) {
      return;
    }

    if (!$this->canBeInside($this->parent)) {
      $context->buildViolation('Ce lieu ne peut pas se trouver dans lui-même ni dans un lieu qu\'il contient.')
        ->atPath('parent')
        ->addViolation();
    }
  }

  public function canBeInside(Lieu $parent): bool
  {
    return $parent !== $this && !in_array($this, $parent->getAncestors(), true);
  }

  public function getSurroundingsMap(): ?string
  {
    return $this->surroundingsMap;
  }

  public function setSurroundingsMap(?string $surroundingsMap): self
  {
    $this->surroundingsMap = $surroundingsMap;

    return $this;
  }

  public function getSurroundingsDesc(): ?string
  {
    return $this->surroundingsDesc;
  }

  public function setSurroundingsDesc(?string $surroundingsDesc): self
  {
    $this->surroundingsDesc = $surroundingsDesc;

    return $this;
  }

  public function getExteriorMap(): ?string
  {
    return $this->exteriorMap;
  }

  public function setExteriorMap(?string $exteriorMap): self
  {
    $this->exteriorMap = $exteriorMap;

    return $this;
  }

  public function getExteriorDesc(): ?string
  {
    return $this->exteriorDesc;
  }

  public function setExteriorDesc(?string $exteriorDesc): self
  {
    $this->exteriorDesc = $exteriorDesc;

    return $this;
  }

  public function isSurroundingsFit(): bool
  {
    return $this->surroundingsFit;
  }

  public function setSurroundingsFit(bool $surroundingsFit): self
  {
    $this->surroundingsFit = $surroundingsFit;

    return $this;
  }

  public function isSurroundingsZoomable(): bool
  {
    return $this->surroundingsZoomable;
  }

  public function setSurroundingsZoomable(bool $surroundingsZoomable): self
  {
    $this->surroundingsZoomable = $surroundingsZoomable;

    return $this;
  }

  public function isExteriorFit(): bool
  {
    return $this->exteriorFit;
  }

  public function setExteriorFit(bool $exteriorFit): self
  {
    $this->exteriorFit = $exteriorFit;

    return $this;
  }

  public function isExteriorZoomable(): bool
  {
    return $this->exteriorZoomable;
  }

  public function setExteriorZoomable(bool $exteriorZoomable): self
  {
    $this->exteriorZoomable = $exteriorZoomable;

    return $this;
  }

  public function isPlanFit(): bool
  {
    return $this->planFit;
  }

  public function setPlanFit(bool $planFit): self
  {
    $this->planFit = $planFit;

    return $this;
  }

  public function isPlanZoomable(): bool
  {
    return $this->planZoomable;
  }

  public function setPlanZoomable(bool $planZoomable): self
  {
    $this->planZoomable = $planZoomable;

    return $this;
  }

  /**
   * @return Collection<int, PlanMarker>
   */
  public function getMarkers(): Collection
  {
    return $this->markers;
  }

  public function hasSurroundings(): bool
  {
    return !empty($this->surroundingsMap) || !empty($this->surroundingsDesc);
  }

  public function hasExterior(): bool
  {
    return !empty($this->exteriorMap) || !empty($this->exteriorDesc);
  }

  public function hasInterior(): bool
  {
    return !empty($this->planMap) || !empty($this->planDesc);
  }

  public function isExplorable(): bool
  {
    return $this->hasSurroundings() || $this->hasExterior() || $this->hasInterior();
  }

  /**
   * @return PlanMarker[]
   */
  public function getMarkersOf(string $plan): array
  {
    return array_values($this->markers->filter(fn (PlanMarker $marker) => $marker->getPlan() === $plan)->toArray());
  }

  public function getMapOf(string $plan): ?string
  {
    return match ($plan) {
      PlanMarker::SURROUNDINGS => $this->surroundingsMap,
      PlanMarker::EXTERIOR => $this->exteriorMap,
      default => $this->planMap,
    };
  }

  public function hasLevel(string $plan): bool
  {
    return match ($plan) {
      PlanMarker::SURROUNDINGS => $this->hasSurroundings(),
      PlanMarker::EXTERIOR => $this->hasExterior(),
      default => $this->hasInterior(),
    };
  }

  public function isFitOf(string $plan): bool
  {
    return match ($plan) {
      PlanMarker::SURROUNDINGS => $this->surroundingsFit,
      PlanMarker::EXTERIOR => $this->exteriorFit,
      default => $this->planFit,
    };
  }

  public function isZoomableOf(string $plan): bool
  {
    return match ($plan) {
      PlanMarker::SURROUNDINGS => $this->surroundingsZoomable,
      PlanMarker::EXTERIOR => $this->exteriorZoomable,
      default => $this->planZoomable,
    };
  }

  public function getMarkerTo(Lieu $target, string $plan): ?PlanMarker
  {
    foreach ($this->getMarkersOf($plan) as $marker) {
      if ($marker->getTarget() === $target && $marker->getX() !== null && $marker->getY() !== null) {
        return $marker;
      }
    }

    return null;
  }

  public function removeMarkersOf(string $plan): self
  {
    foreach ($this->getMarkersOf($plan) as $marker) {
      $this->markers->removeElement($marker);
    }

    return $this;
  }
}
