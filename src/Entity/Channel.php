<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ChannelRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ChannelRepository::class)]
#[ORM\Table(name: '`channel`')]
#[ORM\Index(name: 'idx_channel_is_private', columns: ['is_private'])]
#[ORM\Index(name: 'idx_channel_is_dm', columns: ['is_dm'])]
#[ORM\Index(name: 'idx_channel_workspace_id', columns: ['workspace_id'])]
class Channel
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 255)]
    private ?string $name = null;

    #[ORM\Column(length: 255, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 255)]
    private ?string $slug = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $description = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $isPrivate = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $isDm = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $isTodoList = false;

    #[ORM\Column(options: ['default' => true])]
    private bool $aiModerationEnabled = true;

    #[ORM\Column(type: 'integer', nullable: true, options: ['default' => 6])]
    #[Assert\Range(min: 0)]
    private ?int $messageRetentionMonths = 6;

    #[ORM\ManyToOne(targetEntity: Message::class)]
    #[ORM\JoinColumn(name: 'pinned_message_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Message $pinnedMessage = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $creator = null;

    /**
     * @var Collection<int, User>
     */
    #[ORM\ManyToMany(targetEntity: User::class, inversedBy: 'privateChannels', fetch: 'EXTRA_LAZY')]
    #[ORM\JoinTable(name: 'channel_user')]
    private Collection $members;

    /**
     * @var Collection<int, User>
     */
    #[ORM\ManyToMany(targetEntity: User::class)]
    #[ORM\JoinTable(name: 'channel_administrator')]
    private Collection $administrators;

    #[ORM\ManyToOne(targetEntity: Message::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Message $parentMessage = null;

    /**
     * @var Collection<int, Message>
     */
    #[ORM\OneToMany(targetEntity: Message::class, mappedBy: 'channel', fetch: 'EXTRA_LAZY')]
    private Collection $messages;

    /**
     * @var Collection<int, GroupSubscription>
     */
    #[ORM\OneToMany(targetEntity: GroupSubscription::class, mappedBy: 'channel', cascade: ['all'], orphanRemoval: true)]
    private Collection $groupSubscriptions;

    #[ORM\ManyToOne(targetEntity: Workspace::class, inversedBy: 'channels')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Workspace $workspace = null;

    /**
     * @var Collection<int, KanbanColumn>
     */
    #[ORM\OneToMany(targetEntity: KanbanColumn::class, mappedBy: 'channel', orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $kanbanColumns;

    public function __construct()
    {
        $this->messages = new ArrayCollection();
        $this->members = new ArrayCollection();
        $this->administrators = new ArrayCollection();
        $this->groupSubscriptions = new ArrayCollection();
        $this->kanbanColumns = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    /**
     * @return Collection<int, Message>
     */
    public function getMessages(): Collection
    {
        return $this->messages;
    }

    public function addMessage(Message $message): static
    {
        if (!$this->messages->contains($message)) {
            $this->messages->add($message);
            $message->setChannel($this);
        }
        return $this;
    }

    public function removeMessage(Message $message): static
    {
        if ($this->messages->removeElement($message)) {
            // set the owning side to null (unless already changed)
            if ($message->getChannel() === $this) {
                $message->setChannel(null);
            }
        }
        return $this;
    }

    public function isPrivate(): bool
    {
        return $this->isPrivate;
    }

    // @mago-expect no-boolean-flag-parameter
    public function setIsPrivate(bool $isPrivate): static
    {
        $this->isPrivate = $isPrivate;
        return $this;
    }

    public function isDm(): bool
    {
        return $this->isDm;
    }

    // @mago-expect no-boolean-flag-parameter
    public function setIsDm(bool $isDm): static
    {
        $this->isDm = $isDm;
        return $this;
    }

    public function isTodoList(): bool
    {
        return $this->isTodoList;
    }

    // @mago-expect no-boolean-flag-parameter
    public function setIsTodoList(bool $isTodoList): static
    {
        $this->isTodoList = $isTodoList;

        return $this;
    }

    public function isAiModerationEnabled(): bool
    {
        return $this->aiModerationEnabled;
    }

    // @mago-expect no-boolean-flag-parameter
    public function setAiModerationEnabled(bool $aiModerationEnabled): static
    {
        $this->aiModerationEnabled = $aiModerationEnabled;

        return $this;
    }

    public function isSubChannel(): bool
    {
        return $this->parentMessage !== null;
    }

    public function getParentMessage(): ?Message
    {
        return $this->parentMessage;
    }

    public function setParentMessage(?Message $parentMessage): static
    {
        $this->parentMessage = $parentMessage;

        return $this;
    }

    public function getDmPartner(User $currentUser): ?User
    {
        foreach ($this->getMembers() as $member) {
            if ($member->getId() !== $currentUser->getId()) {
                return $member;
            }
        }
        return null;
    }

    public function getCreator(): ?User
    {
        return $this->creator;
    }

    public function setCreator(?User $creator): static
    {
        $this->creator = $creator;
        return $this;
    }

    /**
     * @return Collection<int, User>
     */
    public function getMembers(): Collection
    {
        return $this->members;
    }

    public function addMember(User $member): static
    {
        if (!$this->members->contains($member)) {
            $this->members->add($member);
        }
        return $this;
    }

    public function removeMember(User $member): static
    {
        $this->members->removeElement($member);
        return $this;
    }

    public function getPinnedMessage(): ?Message
    {
        return $this->pinnedMessage;
    }

    public function setPinnedMessage(?Message $pinnedMessage): static
    {
        $this->pinnedMessage = $pinnedMessage;
        return $this;
    }

    public function getMessageRetentionMonths(): ?int
    {
        return $this->messageRetentionMonths;
    }

    public function setMessageRetentionMonths(?int $messageRetentionMonths): static
    {
        $this->messageRetentionMonths = $messageRetentionMonths;
        return $this;
    }

    /**
     * @return Collection<int, User>
     */
    public function getAdministrators(): Collection
    {
        return $this->administrators;
    }

    public function addAdministrator(User $administrator): static
    {
        if (!$this->administrators->contains($administrator)) {
            $this->administrators->add($administrator);
        }

        return $this;
    }

    public function removeAdministrator(User $administrator): static
    {
        $this->administrators->removeElement($administrator);

        return $this;
    }

    public function isAdministrator(User $user): bool
    {
        if ($this->creator && $this->creator->getId() === $user->getId()) {
            return true;
        }

        if ($this->administrators->contains($user)) {
            return true;
        }

        $workspace = $this->workspace;
        $userGroup = $workspace?->getUserGroup();
        if ($userGroup !== null && $userGroup->isAdministrator($user)) {
            return true;
        }

        return false;
    }

    /**
     * @return Collection<int, GroupSubscription>
     */
    public function getGroupSubscriptions(): Collection
    {
        return $this->groupSubscriptions;
    }

    public function addGroupSubscription(GroupSubscription $groupSubscription): static
    {
        if (!$this->groupSubscriptions->contains($groupSubscription)) {
            $this->groupSubscriptions->add($groupSubscription);
            $groupSubscription->setChannel($this);
        }
        return $this;
    }

    public function removeGroupSubscription(GroupSubscription $groupSubscription): static
    {
        if ($this->groupSubscriptions->removeElement($groupSubscription)) {
            // set the owning side to null (unless already changed)
            if ($groupSubscription->getChannel() === $this) {
                $groupSubscription->setChannel(null);
            }
        }
        return $this;
    }

    public function getWorkspace(): ?Workspace
    {
        if ($this->workspace !== null) {
            return $this->workspace;
        }

        if ($this->parentMessage !== null) {
            return $this->parentMessage->getChannel()?->getWorkspace();
        }

        return null;
    }

    public function setWorkspace(?Workspace $workspace): static
    {
        $this->workspace = $workspace;

        return $this;
    }

    public function isWorkspaceChannel(): bool
    {
        return $this->getWorkspace() !== null;
    }

    /**
     * @return Collection<int, KanbanColumn>
     */
    public function getKanbanColumns(): Collection
    {
        return $this->kanbanColumns;
    }

    public function addKanbanColumn(KanbanColumn $kanbanColumn): static
    {
        if (!$this->kanbanColumns->contains($kanbanColumn)) {
            $this->kanbanColumns->add($kanbanColumn);
            $kanbanColumn->setChannel($this);
        }

        return $this;
    }

    public function removeKanbanColumn(KanbanColumn $kanbanColumn): static
    {
        if ($this->kanbanColumns->removeElement($kanbanColumn)) {
            if ($kanbanColumn->getChannel() === $this) {
                $kanbanColumn->setChannel(null);
            }
        }

        return $this;
    }
}
