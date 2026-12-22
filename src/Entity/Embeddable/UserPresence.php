<?php

declare(strict_types=1);

namespace App\Entity\Embeddable;

use App\Enum\UserPresenceStatus;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
class UserPresence
{
    public const int ONLINE_THRESHOLD_SECONDS = 300;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastActiveAt = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $statusOverride = null;

    public function getLastActiveAt(): ?\DateTimeImmutable
    {
        return $this->lastActiveAt;
    }

    public function setLastActiveAt(?\DateTimeImmutable $lastActiveAt): static
    {
        $this->lastActiveAt = $lastActiveAt;

        return $this;
    }

    public function getStatusOverride(): ?string
    {
        return $this->statusOverride;
    }

    public function getStatusOverrideEnum(): ?UserPresenceStatus
    {
        return $this->statusOverride !== null ? UserPresenceStatus::tryFrom($this->statusOverride) : null;
    }

    public function setStatusOverride(UserPresenceStatus|string|null $statusOverride): static
    {
        $this->statusOverride = $statusOverride instanceof UserPresenceStatus
            ? $statusOverride->value
            : $statusOverride;

        return $this;
    }

    public function getStatus(): string
    {
        if ($this->statusOverride !== null && $this->statusOverride !== UserPresenceStatus::AUTO->value) {
            return $this->statusOverride;
        }

        if (
            $this->lastActiveAt !== null
            && $this->lastActiveAt->getTimestamp() > (time() - self::ONLINE_THRESHOLD_SECONDS)
        ) {
            return UserPresenceStatus::ONLINE->value;
        }

        return UserPresenceStatus::OFFLINE->value;
    }

    public function getStatusEnum(): UserPresenceStatus
    {
        return UserPresenceStatus::tryFrom($this->getStatus()) ?? UserPresenceStatus::OFFLINE;
    }

    public function getStatusLabel(): string
    {
        return match ($this->getStatus()) {
            UserPresenceStatus::ONLINE->value => 'status.online',
            UserPresenceStatus::AWAY->value => 'status.away',
            UserPresenceStatus::BUSY->value => 'status.busy',
            default => 'status.offline',
        };
    }
}
