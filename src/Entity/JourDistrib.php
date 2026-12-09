<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: \App\Repository\JourDistribRepository::class)]
class JourDistrib
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'date')]
    private $date;

    /** La commande la plus récente en premier */
    #[ORM\OneToMany(targetEntity: Commande::class, mappedBy: 'jourDistrib', cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['date' => \SortDirection::Descending, 'id' => \SortDirection::Descending])]
    private $commandes;

    #[ORM\Column(type: 'float')]
    private $total;

    #[ORM\Column(type: 'float', nullable: true)]
    private $poidRestant;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private $closed;

    #[ORM\ManyToMany(targetEntity: Product::class, inversedBy: 'jourDistribs')]
    private $products;

    #[ORM\Column(type: 'date', nullable: true)]
    private $dateLivraison;

    #[ORM\Column(type: 'boolean')]
    private $limite;

    // Plafonds par adhérent sur cette vente (toutes ses commandes additionnées) ; null = pas de limite
    #[ORM\Column(type: 'float', nullable: true)]
    private $maxPoidsParAdherent;

    #[ORM\Column(type: 'float', nullable: true)]
    private $maxMontantParAdherent;

    // Lieu de la distribution, affiché aux clients et aux bénévoles
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $lieu;

    #[ORM\OneToMany(targetEntity: CreneauRetrait::class, mappedBy: 'jourDistrib', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['debut' => \SortDirection::Ascending])]
    private $creneaux;

    #[ORM\OneToMany(targetEntity: PosteBenevole::class, mappedBy: 'jourDistrib', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['debut' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    private $postes;

    public function __construct()
    {
        $this->commandes = new ArrayCollection();
        $this->products = new ArrayCollection();
        $this->creneaux = new ArrayCollection();
        $this->postes = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): ?\DateTimeInterface
    {
        setlocale(LC_TIME, 'fr_FR.UTF8', 'fr.UTF8', 'fr_FR.UTF-8', 'fr.UTF-8');
        return $this->date;
    }

    public function setDate(\DateTimeInterface $date): self
    {
        $this->date = $date;

        return $this;
    }

    /**
     * Fin des commandes : le jour de la date limite à 23 h 59 (inclus).
     */
    public function getFinCommandes(): ?\DateTimeImmutable
    {
        return null !== $this->date ? \DateTimeImmutable::createFromInterface($this->date)->setTime(23, 59, 59) : null;
    }

    /**
     * Commandes acceptées : vente non fermée et date limite pas encore passée.
     * Le poids disponible et la limite d'une commande par personne sont
     * vérifiés à part.
     */
    public function isCommandesOuvertes(?\DateTimeInterface $maintenant = null): bool
    {
        $fin = $this->getFinCommandes();

        return !$this->closed && null !== $fin && ($maintenant ?? new \DateTimeImmutable()) <= $fin;
    }

    /**
     * @return Collection|Commande[]
     */
    public function getCommandes(): Collection
    {
        return $this->commandes;
    }

    public function addCommande(Commande $commande): self
    {
        if (!$this->commandes->contains($commande)) {
            $this->commandes[] = $commande;
            $commande->setJourDistrib($this);
        }

        return $this;
    }

    public function removeCommande(Commande $commande): self
    {
        if ($this->commandes->contains($commande)) {
            $this->commandes->removeElement($commande);
            // set the owning side to null (unless already changed)
            if ($commande->getJourDistrib() === $this) {
                $commande->setJourDistrib(null);
            }
        }

        return $this;
    }
    public function __toString() {
        // to show the name of the Category in the select
        if(is_null($this->date)) {
            return 'NULL';
        }  
        return gettype($this->date);
        // to show the id of the Category in the select
        // return $this->id;
    }

    public function getTotal(): ?float
    {
        return $this->total;
    }

    public function setTotal(float $total): self
    {
        $this->total = $total;

        return $this;
    }

    public function getPoidRestant(): ?float
    {
        return $this->poidRestant;
    }

    public function setPoidRestant(?float $poidRestant): self
    {
        $this->poidRestant = $poidRestant;

        return $this;
    }

    public function getClosed(): ?bool
    {
        return $this->closed;
    }

    public function setClosed(?bool $closed): self
    {
        $this->closed = $closed;

        return $this;
    }

    /**
     * @return Collection|Product[]
     */
    public function getProducts(): Collection
    {
        return $this->products;
    }

    public function addProduct(Product $product): self
    {
        if (!$this->products->contains($product)) {
            $this->products[] = $product;
            $product->addJourDistrib($this);
        }

        return $this;
    }

    public function removeProduct(Product $product): self
    {
        if ($this->products->contains($product)) {
            $this->products->removeElement($product);
            $product->removeJourDistrib($this);
        }

        return $this;
    }

    public function getDateLivraison(): ?\DateTimeInterface
    {
        return $this->dateLivraison;
    }

    public function setDateLivraison(?\DateTimeInterface $dateLivraison): self
    {
        $this->dateLivraison = $dateLivraison;

        return $this;
    }

    /** Poids maximum (kg) qu'un adhérent peut commander sur cette vente ; null = pas de limite. */
    public function getMaxPoidsParAdherent(): ?float
    {
        return $this->maxPoidsParAdherent;
    }

    public function setMaxPoidsParAdherent(?float $maxPoidsParAdherent): self
    {
        $this->maxPoidsParAdherent = $maxPoidsParAdherent ?: null;

        return $this;
    }

    /** Montant maximum (€, prix initial) qu'un adhérent peut commander sur cette vente ; null = pas de limite. */
    public function getMaxMontantParAdherent(): ?float
    {
        return $this->maxMontantParAdherent;
    }

    public function setMaxMontantParAdherent(?float $maxMontantParAdherent): self
    {
        $this->maxMontantParAdherent = $maxMontantParAdherent ?: null;

        return $this;
    }

    public function hasPlafondAdherent(): bool
    {
        return null !== $this->maxPoidsParAdherent || null !== $this->maxMontantParAdherent;
    }

    public function getLimite(): ?bool
    {
        return $this->limite;
    }

    public function setLimite(bool $limite): self
    {
        $this->limite = $limite;

        return $this;
    }

    /**
     * Jour de la distribution : date de livraison, sinon date de la vente.
     */
    public function getDateDistribution(): \DateTimeImmutable
    {
        $date = $this->dateLivraison ?? $this->date;

        return \DateTimeImmutable::createFromInterface($date)->setTime(0, 0);
    }

    public function getLieu(): ?string
    {
        return $this->lieu;
    }

    public function setLieu(?string $lieu): self
    {
        $this->lieu = null !== $lieu && '' !== trim($lieu) ? trim($lieu) : null;

        return $this;
    }

    /**
     * @return Collection|CreneauRetrait[]
     */
    public function getCreneaux(): Collection
    {
        return $this->creneaux;
    }

    public function addCreneau(CreneauRetrait $creneau): self
    {
        if (!$this->creneaux->contains($creneau)) {
            $this->creneaux[] = $creneau;
        }

        return $this;
    }

    public function removeCreneau(CreneauRetrait $creneau): self
    {
        $this->creneaux->removeElement($creneau);

        return $this;
    }

    public function hasCreneaux(): bool
    {
        return !$this->creneaux->isEmpty();
    }

    /**
     * @return Collection|PosteBenevole[]
     */
    public function getPostes(): Collection
    {
        return $this->postes;
    }

    public function addPoste(PosteBenevole $poste): self
    {
        if (!$this->postes->contains($poste)) {
            $this->postes[] = $poste;
        }

        return $this;
    }

    public function removePoste(PosteBenevole $poste): self
    {
        $this->postes->removeElement($poste);

        return $this;
    }
}
