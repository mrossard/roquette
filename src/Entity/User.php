<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Embeddable\UserBan;
use App\Entity\Embeddable\UserPreferences;
use App\Entity\Embeddable\UserPresence;
use App\Enum\UserLocale;
use App\Enum\UserPresenceStatus;
use App\Enum\UserTheme;
use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

// @mago-expect lint:too-many-methods Facade accessors delegate to UserPreferences, UserPresence, and UserBan embeddables
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_USERNAME', fields: ['username'])]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_EMAIL', fields: ['email'])]
#[ORM\UniqueConstraint(name: 'UNIQ_USER_SLUG', fields: ['slug'])]
#[ORM\UniqueConstraint(name: 'UNIQ_USER_OAUTH', fields: ['oauthId', 'oauthProvider'])]
#[ORM\Index(name: 'idx_user_last_active', columns: ['last_active_at'])]
#[ORM\Index(name: 'idx_user_email_verification_token', columns: ['email_verification_token'])]
#[UniqueEntity(fields: ['username'], message: 'Ce nom d\'utilisateur est déjà pris.')]
#[UniqueEntity(fields: ['email'], message: 'Cette adresse email est déjà utilisée.')]
#[UniqueEntity(fields: ['slug'], errorPath: 'username', message: 'Ce nom d\'utilisateur est déjà pris.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    public const string ROBOT_USERNAME = 'robot-roquette';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 180)]
    #[Assert\Regex(pattern: '/^[a-zA-Z0-9_\-\.]+$/', message: 'username.regex')]
    private ?string $username = null;

    #[ORM\Column(length: 180)]
    private ?string $slug = null;

    #[ORM\Column(length: 180, nullable: true, unique: true)]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private ?string $email = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $emailVerifiedAt = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $emailVerificationToken = null;

    /**
     * @var list<string> The user roles
     */
    #[ORM\Column]
    private array $roles = [];

    /**
     * @var ?string The hashed password
     */
    #[ORM\Column]
    private ?string $password = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $displayName = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $oauthId = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $oauthProvider = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $admin = false;

    #[ORM\Embedded(class: UserPreferences::class, columnPrefix: false)]
    #[Assert\Valid]
    private UserPreferences $preferences;

    #[ORM\Embedded(class: UserPresence::class, columnPrefix: false)]
    #[Assert\Valid]
    private UserPresence $presence;

    #[ORM\Embedded(class: UserBan::class, columnPrefix: false)]
    #[Assert\Valid]
    private UserBan $ban;

    /**
     * @var Collection<int, Channel>
     */
    #[ORM\ManyToMany(targetEntity: Channel::class, mappedBy: 'members')]
    private Collection $privateChannels;

    /**
     * @var Collection<int, Message>
     */
    #[ORM\ManyToMany(targetEntity: Message::class)]
    #[ORM\JoinTable(name: 'user_saved_messages')]
    private Collection $savedMessages;

    /**
     * @var Collection<int, Reaction>
     */
    #[ORM\OneToMany(targetEntity: Reaction::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $reactions;

    /**
     * @var Collection<int, Workspace>
     */
    #[ORM\ManyToMany(targetEntity: Workspace::class, mappedBy: 'members')]
    private Collection $workspaces;

    public function __construct()
    {
        $this->privateChannels = new ArrayCollection();
        $this->savedMessages = new ArrayCollection();
        $this->reactions = new ArrayCollection();
        $this->workspaces = new ArrayCollection();
        $this->preferences = new UserPreferences();
        $this->presence = new UserPresence();
        $this->ban = new UserBan();
    }

    public function getPreferences(): UserPreferences
    {
        return $this->preferences;
    }

    public function getPresence(): UserPresence
    {
        return $this->presence;
    }

    public function getBan(): UserBan
    {
        return $this->ban;
    }

    /**
     * @return list<int>|null
     */
    public function getChannelOrder(): ?array
    {
        return $this->preferences->getChannelOrder();
    }

    /**
     * @param list<int>|null $channelOrder
     */
    public function setChannelOrder(?array $channelOrder): static
    {
        $this->preferences->setChannelOrder($channelOrder);

        return $this;
    }

    /**
     * @return list<int>
     */
    public function getFavoriteChannelIds(): array
    {
        return $this->preferences->getFavoriteChannelIds();
    }

    /**
     * @param list<int>|null $favoriteChannelIds
     */
    public function setFavoriteChannelIds(?array $favoriteChannelIds): static
    {
        $this->preferences->setFavoriteChannelIds($favoriteChannelIds);

        return $this;
    }

    public function isChannelFavorite(Channel $channel): bool
    {
        return $this->preferences->isChannelFavorite($channel);
    }

    public function addFavoriteChannel(Channel $channel): static
    {
        $this->preferences->addFavoriteChannel($channel);

        return $this;
    }

    public function removeFavoriteChannel(Channel $channel): static
    {
        $this->preferences->removeFavoriteChannel($channel);

        return $this;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function getHue(): int
    {
        return $this->preferences->getHueForUsername($this->username);
    }

    public function getCustomHue(): ?int
    {
        return $this->preferences->getCustomHue();
    }

    public function setCustomHue(?int $customHue): static
    {
        $this->preferences->setCustomHue($customHue);

        return $this;
    }

    public function getTheme(): string
    {
        return $this->preferences->getTheme();
    }

    public function getThemeEnum(): UserTheme
    {
        return $this->preferences->getThemeEnum();
    }

    public function setTheme(UserTheme|string $theme): static
    {
        $this->preferences->setTheme($theme);

        return $this;
    }

    public function getLocale(): string
    {
        return $this->preferences->getLocale();
    }

    public function getLocaleEnum(): UserLocale
    {
        return $this->preferences->getLocaleEnum();
    }

    public function setLocale(UserLocale|string $locale): static
    {
        $this->preferences->setLocale($locale);

        return $this;
    }

    public function isAdmin(): bool
    {
        return $this->admin;
    }

    public function setAdmin(bool $admin): static
    {
        $this->admin = $admin;

        return $this;
    }

    public function getBannedAt(): ?\DateTimeImmutable
    {
        return $this->ban->getBannedAt();
    }

    public function setBannedAt(?\DateTimeImmutable $bannedAt): static
    {
        $this->ban->setBannedAt($bannedAt);

        return $this;
    }

    public function getBannedReason(): ?string
    {
        return $this->ban->getBannedReason();
    }

    public function setBannedReason(?string $bannedReason): static
    {
        $this->ban->setBannedReason($bannedReason);

        return $this;
    }

    public function isBanned(): bool
    {
        return $this->ban->isBanned();
    }

    public function getDisplayName(): ?string
    {
        return $this->displayName;
    }

    public function setDisplayName(?string $displayName): static
    {
        $this->displayName = $displayName;

        return $this;
    }

    public function setUsername(string $username): static
    {
        $this->username = $username;
        $this->slug = $this->generateSlug($username);

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getEmailVerifiedAt(): ?\DateTimeImmutable
    {
        return $this->emailVerifiedAt;
    }

    public function setEmailVerifiedAt(?\DateTimeImmutable $emailVerifiedAt): static
    {
        $this->emailVerifiedAt = $emailVerifiedAt;

        return $this;
    }

    public function getEmailVerificationToken(): ?string
    {
        return $this->emailVerificationToken;
    }

    public function setEmailVerificationToken(#[\SensitiveParameter] ?string $emailVerificationToken): static
    {
        $this->emailVerificationToken = $emailVerificationToken;

        return $this;
    }

    public function isEmailVerified(): bool
    {
        return $this->emailVerifiedAt !== null;
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     *
     * @return non-empty-string
     */
    public function getUserIdentifier(): string
    {
        $identifier = (string) $this->username;
        if ($identifier === '') {
            throw new \LogicException('User identifier cannot be empty.');
        }

        return $identifier;
    }

    /**
     * @see UserInterface
     *
     * @return list<string>
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every user at least has ROLE_USER
        $roles[] = 'ROLE_USER';

        if ($this->admin) {
            $roles[] = 'ROLE_ADMIN';
        }

        return array_values(array_unique($roles));
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(#[\SensitiveParameter] string $password): static
    {
        $this->password = $password;

        return $this;
    }

    /**
     * @see UserInterface
     */
    public function eraseCredentials(): void
    {
        // If you store any temporary, sensitive data on the user, clear it here
    }

    /**
     * @return Collection<int, Channel>
     */
    public function getPrivateChannels(): Collection
    {
        return $this->privateChannels;
    }

    public function addPrivateChannel(Channel $privateChannel): static
    {
        if (!$this->privateChannels->contains($privateChannel)) {
            $this->privateChannels->add($privateChannel);
            $privateChannel->addMember($this);
        }

        return $this;
    }

    public function removePrivateChannel(Channel $privateChannel): static
    {
        if ($this->privateChannels->removeElement($privateChannel)) {
            $privateChannel->removeMember($this);
        }

        return $this;
    }

    public function getLastActiveAt(): ?\DateTimeImmutable
    {
        return $this->presence->getLastActiveAt();
    }

    public function setLastActiveAt(?\DateTimeImmutable $lastActiveAt): static
    {
        $this->presence->setLastActiveAt($lastActiveAt);

        return $this;
    }

    public function getStatusOverride(): ?string
    {
        return $this->presence->getStatusOverride();
    }

    public function getPresenceStatusOverride(): ?UserPresenceStatus
    {
        return $this->presence->getStatusOverrideEnum();
    }

    public function setStatusOverride(UserPresenceStatus|string|null $statusOverride): static
    {
        $this->presence->setStatusOverride($statusOverride);

        return $this;
    }

    public function getStatus(): string
    {
        return $this->presence->getStatus();
    }

    public function getPresenceStatus(): UserPresenceStatus
    {
        return $this->presence->getStatusEnum();
    }

    public function getStatusLabel(): string
    {
        return $this->presence->getStatusLabel();
    }

    public function getOauthId(): ?string
    {
        return $this->oauthId;
    }

    public function setOauthId(?string $oauthId): static
    {
        $this->oauthId = $oauthId;

        return $this;
    }

    public function getOauthProvider(): ?string
    {
        return $this->oauthProvider;
    }

    public function setOauthProvider(?string $oauthProvider): static
    {
        $this->oauthProvider = $oauthProvider;

        return $this;
    }

    public function isMentionNotificationsEnabled(): bool
    {
        return $this->preferences->isMentionNotificationsEnabled();
    }

    public function setMentionNotificationsEnabled(bool $mentionNotificationsEnabled): static
    {
        $this->preferences->setMentionNotificationsEnabled($mentionNotificationsEnabled);

        return $this;
    }

    /**
     * @return Collection<int, Message>
     */
    public function getSavedMessages(): Collection
    {
        return $this->savedMessages;
    }

    public function addSavedMessage(Message $message): static
    {
        if (!$this->savedMessages->contains($message)) {
            $this->savedMessages->add($message);
        }

        return $this;
    }

    public function removeSavedMessage(Message $message): static
    {
        $this->savedMessages->removeElement($message);

        return $this;
    }

    public function hasSavedMessage(Message $message): bool
    {
        return $this->savedMessages->contains($message);
    }

    /**
     * @return Collection<int, Reaction>
     */
    public function getReactions(): Collection
    {
        return $this->reactions;
    }

    /**
     * @return Collection<int, Workspace>
     */
    public function getWorkspaces(): Collection
    {
        return $this->workspaces;
    }

    public function addWorkspace(Workspace $workspace): static
    {
        if (!$this->workspaces->contains($workspace)) {
            $this->workspaces->add($workspace);
            $workspace->addMember($this);
        }

        return $this;
    }

    public function removeWorkspace(Workspace $workspace): static
    {
        if ($this->workspaces->removeElement($workspace)) {
            $workspace->removeMember($this);
        }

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

    private function generateSlug(string $username): string
    {
        $slug = (string) preg_replace('/[^a-z0-9]+/i', '-', $username);

        return trim(strtolower($slug), '-');
    }

    public function isEqualTo(UserInterface $user): bool
    {
        if (!$user instanceof self) {
            return false;
        }

        if ($this->getUserIdentifier() !== $user->getUserIdentifier()) {
            return false;
        }

        if (!hash_equals((string) $this->getPassword(), (string) $user->getPassword())) {
            return false;
        }

        // A banned user is never equal to a valid session user
        if ($this->isBanned() !== $user->isBanned() || $user->isBanned() || $this->isBanned()) {
            return false;
        }

        return true;
    }
}
