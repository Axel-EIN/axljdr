<?php

namespace App\Entity;

use App\Repository\StageRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @ORM\Entity(repositoryClass=StageRepository::class)
 */
class Stage
{
    /**
     * @ORM\Id
     * @ORM\GeneratedValue
     * @ORM\Column(type="integer")
     */
    private $id;

    /**
     * @ORM\Column(type="string", length=255)
     * @Assert\NotBlank
     * @Assert\Length(max=255)
     */
    private $title;

    /**
     * @ORM\Column(type="string", length=255, nullable=true)
     */
    private $image;

    /**
     * @ORM\ManyToOne(targetEntity=Lieu::class)
     * @ORM\JoinColumn(onDelete="SET NULL")
     */
    private $location;

    /**
     * @ORM\ManyToMany(targetEntity=Personnage::class)
     * @ORM\JoinTable(name="stage_character")
     * @ORM\OrderBy({"nom" = "ASC", "prenom" = "ASC"})
     */
    private $characters;

    /**
     * @ORM\Column(type="string", length=16, nullable=true)
     * @Assert\Choice(callback={"App\Entity\Ambience", "timeKeys"})
     */
    private $timeOfDay;

    /**
     * @ORM\Column(type="string", length=16, nullable=true)
     * @Assert\Choice(callback={"App\Entity\Ambience", "weatherKeys"})
     */
    private $weather;

    /**
     * @ORM\Column(type="integer")
     */
    private $position = 0;

    public function __construct()
    {
        $this->characters = new ArrayCollection();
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

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function setImage(?string $image): self
    {
        $this->image = $image;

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

    public function getTimeOfDayLabel(): ?string
    {
        return Ambience::TIMES[$this->timeOfDay] ?? null;
    }

    public function getWeatherLabel(): ?string
    {
        return Ambience::WEATHERS[$this->weather] ?? null;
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
