<?php

declare(strict_types=1);

namespace App\Entity\Embeddable;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
class UserBan
{
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $bannedAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $bannedReason = null;

    public function getBannedAt(): ?\DateTimeImmutable
    {
        return $this->bannedAt;
    }

    public function setBannedAt(?\DateTimeImmutable $bannedAt): static
    {
        $this->bannedAt = $bannedAt;

        return $this;
    }

    public function getBannedReason(): ?string
    {
        return $this->bannedReason;
    }

    public function setBannedReason(?string $bannedReason): static
    {
        $this->bannedReason = $bannedReason;

        return $this;
    }

    public function isBanned(): bool
    {
        return $this->bannedAt !== null;
    }

    public function ban(?string $reason = null, ?\DateTimeImmutable $at = null): static
    {
        $this->bannedAt = $at ?? new \DateTimeImmutable();
        $this->bannedReason = $reason;

        return $this;
    }

    public function unban(): static
    {
        $this->bannedAt = null;
        $this->bannedReason = null;

        return $this;
    }
}
