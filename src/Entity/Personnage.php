<?php

namespace App\Entity;

use App\Repository\PersonnageRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * @ORM\Entity(repositoryClass=PersonnageRepository::class)
 * @ORM\HasLifecycleCallbacks
 */
class Personnage
{
    use PublishableTrait;

    /**
     * @ORM\Id
     * @ORM\GeneratedValue
     * @ORM\Column(type="integer")
     */
    private $id;

    /**
     * @ORM\Column(type="string", length=255)
     */
    private $prenom;

    /**
     * @ORM\Column(type="string", length=255, nullable=true)
     */
    private $nom;

    /**
     * @ORM\Column(type="string", length=255, nullable=true)
     */
    private $titres;

    /**
     * @ORM\Column(type="string", length=255, nullable=true)
     */
    private $icone;

    /**
     * @ORM\Column(type="string", length=255, nullable=true)
     */
    private $illustration;

    /**
     * @ORM\Column(type="text", nullable=true)
     */
    private $description;

    /**
     * @ORM\Column(type="text", nullable=true)
     */
    private $playerNotes;

    /**
     * @ORM\Column(type="text", nullable=true)
     */
    private $gmNotes;

    /**
     * @ORM\Column(type="boolean")
     */
    private $estPj;

    /**
     * @ORM\ManyToOne(targetEntity=Clan::class, inversedBy="personnages")
     * @ORM\JoinColumn(nullable=true)
     */
    private $clan;

    /**
     * @ORM\ManyToOne(targetEntity=Famille::class, inversedBy="personnages")
     * @ORM\JoinColumn(nullable=true)
     */
    private $famille;

    /**
     * @ORM\ManyToOne(targetEntity=Classe::class, inversedBy="personnages")
     * @ORM\JoinColumn(nullable=true)
     */
    private $classe;

    /**
     * @ORM\ManyToOne(targetEntity=Ecole::class, inversedBy="personnages")
     * @ORM\JoinColumn(nullable=true)
     */
    private $ecole;

    /**
     * @ORM\ManyToOne(targetEntity=Utilisateur::class, inversedBy="personnages")
     */
    private $joueur;

    /**
     * @ORM\OneToMany(targetEntity=Archive::class, mappedBy="auteur")
     */
    private $archives;

    /**
     * @ORM\OneToOne(targetEntity=FichePersonnage::class, mappedBy="personnage", cascade={"persist", "remove"})
     */
    private $fichePersonnage;

    /**
     * @ORM\OneToMany(targetEntity=Participation::class, mappedBy="personnage", orphanRemoval=true)
     */
    private $participations;

    /**
     * @ORM\Column(type="smallint")
     */
    private $status = Status::ALIVE;

    /**
     * @ORM\Column(type="string", length=255, nullable=true)
     */
    private $genre;

    /**
     * @ORM\Column(type="text", nullable=true)
     */
    private $citation;

    public function __construct()
    {
        $this->archives = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPrenom(): ?string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): self
    {
        $this->prenom = $prenom;

        return $this;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(?string $nom): self
    {
        $this->nom = $nom;

        return $this;
    }

    public function getNomComplet(): string
    {
        return trim($this->nom . ' ' . $this->prenom);
    }

    public function getTitres(): ?string
    {
        return $this->titres;
    }

    public function setTitres(?string $titres): self
    {
        $this->titres = $titres;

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

    public function getIllustration(): ?string
    {
        return $this->illustration;
    }

    public function setIllustration(?string $illustration): self
    {
        $this->illustration = $illustration;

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

    public function getPlayerNotes(): ?string
    {
        return $this->playerNotes;
    }

    public function setPlayerNotes(?string $playerNotes): self
    {
        $this->playerNotes = $playerNotes;

        return $this;
    }

    public function getGmNotes(): ?string
    {
        return $this->gmNotes;
    }

    public function setGmNotes(?string $gmNotes): self
    {
        $this->gmNotes = $gmNotes;

        return $this;
    }

    public function getEstPj(): ?bool
    {
        return $this->estPj;
    }

    public function setEstPj(bool $estPj): self
    {
        $this->estPj = $estPj;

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

    public function getFamille(): ?Famille
    {
        return $this->famille;
    }

    public function setFamille(?Famille $famille): self
    {
        $this->famille = $famille;

        return $this;
    }

    public function getClasse(): ?Classe
    {
        return $this->classe;
    }

    public function setClasse(?Classe $classe): self
    {
        $this->classe = $classe;

        return $this;
    }

    public function getEcole(): ?Ecole
    {
        return $this->ecole;
    }

    public function setEcole(?Ecole $ecole): self
    {
        $this->ecole = $ecole;

        return $this;
    }

    public function getJoueur(): ?Utilisateur
    {
        return $this->joueur;
    }

    public function setJoueur(?Utilisateur $joueur): self
    {
        $this->joueur = $joueur;

        return $this;
    }

    /**
     * @return Collection|Archive[]
     */
    public function getArchives(): Collection
    {
        return $this->archives;
    }

    public function addArchive(Archive $archive): self
    {
        if (!$this->archives->contains($archive)) {
            $this->archives[] = $archive;
            $archive->setAuteur($this);
        }

        return $this;
    }

    public function removeArchive(Archive $archive): self
    {
        if ($this->archives->removeElement($archive)) {
            if ($archive->getAuteur() === $this) {
                $archive->setAuteur(null);
            }
        }

        return $this;
    }

    public function getFichePersonnage(): ?FichePersonnage
    {
        return $this->fichePersonnage;
    }

    public function setFichePersonnage(FichePersonnage $fichePersonnage): self
    {
        if ($fichePersonnage->getPersonnage() !== $this) {
            $fichePersonnage->setPersonnage($this);
        }

        $this->fichePersonnage = $fichePersonnage;

        return $this;
    }

    /**
     * @return Collection|Participation[]
     */
    public function getParticipations(): Collection
    {
        return $this->participations;
    }

    public function addParticipation(Participation $une_participation): self
    {
        if (!$this->participations->contains($une_participation)) {
            $this->participations[] = $une_participation;
            $une_participation->setPersonnage($this);
        }

        return $this;
    }

    public function removeParticipation(Participation $une_participation): self
    {
        if ($this->participations->removeElement($une_participation)) {
            if ($une_participation->getPersonnage() === $this) {
                $une_participation->setPersonnage(null);
            }
        }

        return $this;
    }

    public function getStatus(): ?int
    {
        return $this->status;
    }

    public function isDead(): bool
    {
        return $this->status === Status::DEAD;
    }

    public function isMissing(): bool
    {
        return $this->status === Status::MISSING;
    }

    public function setStatus(int $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getGenre(): ?string
    {
        return $this->genre;
    }

    public function setGenre(?string $genre): self
    {
        $this->genre = $genre;

        return $this;
    }

    public function getCitation(): ?string
    {
        return $this->citation;
    }

    public function setCitation(?string $citation): self
    {
        $citation = preg_replace('/^[\s«"“]+|[\s»"”]+$/u', '', (string) $citation);
        $this->citation = $citation !== '' ? $citation : null;

        return $this;
    }
}
