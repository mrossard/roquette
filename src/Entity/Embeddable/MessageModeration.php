<?php

declare(strict_types=1);

namespace App\Entity\Embeddable;

use App\Enum\ModerationStatus;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
class MessageModeration
{
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $moderationStatus = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $moderationReason = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $originalContent = null;

    public function getModerationStatus(): ?string
    {
        return $this->moderationStatus;
    }

    public function getStatusEnum(): ?ModerationStatus
    {
        return $this->moderationStatus !== null ? ModerationStatus::tryFrom($this->moderationStatus) : null;
    }

    public function setModerationStatus(ModerationStatus|string|null $moderationStatus): static
    {
        $this->moderationStatus = $moderationStatus instanceof ModerationStatus
            ? $moderationStatus->value
            : $moderationStatus;

        return $this;
    }

    public function getModerationReason(): ?string
    {
        return $this->moderationReason;
    }

    public function setModerationReason(?string $moderationReason): static
    {
        $this->moderationReason = $moderationReason;

        return $this;
    }

    public function getOriginalContent(): ?string
    {
        return $this->originalContent;
    }

    public function setOriginalContent(?string $originalContent): static
    {
        $this->originalContent = $originalContent;

        return $this;
    }

    public function isFlagged(): bool
    {
        return $this->moderationStatus === ModerationStatus::FLAGGED->value;
    }

    public function isClean(): bool
    {
        return $this->moderationStatus === null || $this->moderationStatus === ModerationStatus::CLEAN->value;
    }
}
