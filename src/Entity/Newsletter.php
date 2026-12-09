<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: \App\Repository\NewsletterRepository::class)]
class Newsletter
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotBlank(message: 'Vous devez renseigner un sujet.')]
    #[Assert\Length(max: 255)]
    private $subject;

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(message: 'Le contenu de la newsletter est vide.')]
    private $content;

    #[ORM\Column(type: 'datetime_immutable')]
    private $createdAt;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private $sentAt;

    #[ORM\Column(type: 'integer', nullable: true)]
    private $recipientCount;

    #[ORM\Column(type: 'integer', nullable: true)]
    private $failedCount;

    // Groupes destinataires ; aucun = tous les abonnés
    #[ORM\ManyToMany(targetEntity: NewsletterGroup::class)]
    #[ORM\JoinTable(name: 'newsletter_target_group')]
    #[ORM\OrderBy(['name' => \SortDirection::Ascending])]
    private $groups;

    // Historique : supprimé avec la newsletter
    #[ORM\OneToMany(targetEntity: NewsletterDelivery::class, mappedBy: 'newsletter', cascade: ['remove'])]
    private $deliveries;

    // Uniquement les clients de cette vente (en plus des groupes éventuels)
    #[ORM\ManyToOne(targetEntity: JourDistrib::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private $jourDistrib;

    // Pièces jointes : supprimées avec la newsletter (ou retirées une à une)
    #[ORM\OneToMany(targetEntity: NewsletterAttachment::class, mappedBy: 'newsletter', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => \SortDirection::Ascending])]
    private $attachments;

    // Uniquement les adhérents à jour (adhésion couvrant le jour de l'envoi),
    // en plus des groupes et de la vente éventuels
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private $adherentsOnly = false;

    // Bouton « Commander » vers le site à la fin de l'e-mail
    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private $orderButton = true;

    public function __construct()
    {
        $this->attachments = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->groups = new ArrayCollection();
        $this->deliveries = new ArrayCollection();
    }

    /**
     * @return Collection|NewsletterAttachment[]
     */
    public function getAttachments(): Collection
    {
        return $this->attachments;
    }

    public function addAttachment(NewsletterAttachment $attachment): self
    {
        if (!$this->attachments->contains($attachment)) {
            $this->attachments[] = $attachment;
        }

        return $this;
    }

    public function removeAttachment(NewsletterAttachment $attachment): self
    {
        $this->attachments->removeElement($attachment);

        return $this;
    }

    public function isAdherentsOnly(): bool
    {
        return (bool) $this->adherentsOnly;
    }

    public function setAdherentsOnly(bool $adherentsOnly): self
    {
        $this->adherentsOnly = $adherentsOnly;

        return $this;
    }

    public function hasOrderButton(): bool
    {
        return (bool) $this->orderButton;
    }

    public function setOrderButton(bool $orderButton): self
    {
        $this->orderButton = $orderButton;

        return $this;
    }

    public function getJourDistrib(): ?JourDistrib
    {
        return $this->jourDistrib;
    }

    public function setJourDistrib(?JourDistrib $jourDistrib): self
    {
        $this->jourDistrib = $jourDistrib;

        return $this;
    }

    /**
     * @return Collection|NewsletterGroup[]
     */
    public function getGroups(): Collection
    {
        return $this->groups;
    }

    public function addGroup(NewsletterGroup $group): self
    {
        if (!$this->groups->contains($group)) {
            $this->groups[] = $group;
        }

        return $this;
    }

    public function removeGroup(NewsletterGroup $group): self
    {
        $this->groups->removeElement($group);

        return $this;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    public function setSubject(?string $subject): self
    {
        $this->subject = $subject;

        return $this;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function setContent(?string $content): self
    {
        $this->content = $content;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getSentAt(): ?\DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function isSent(): bool
    {
        return null !== $this->sentAt;
    }

    public function getRecipientCount(): ?int
    {
        return $this->recipientCount;
    }

    public function getFailedCount(): ?int
    {
        return $this->failedCount;
    }

    public function markSent(int $recipientCount, int $failedCount): self
    {
        $this->sentAt = new \DateTimeImmutable();
        $this->recipientCount = $recipientCount;
        $this->failedCount = $failedCount;

        return $this;
    }
}
