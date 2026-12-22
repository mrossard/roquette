<?php

declare(strict_types=1);

namespace App\Entity\Embeddable;

use App\Enum\TaskPriority;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Embeddable]
class MessageTaskMetadata
{
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dueAt = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: ['low', 'medium', 'high', 'urgent'])]
    private ?string $priority = null;

    /**
     * @var list<string>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $labels = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $isCompleted = false;

    public function getDueAt(): ?\DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function setDueAt(?\DateTimeImmutable $dueAt): static
    {
        $this->dueAt = $dueAt;

        return $this;
    }

    public function getPriority(): ?string
    {
        return $this->priority;
    }

    public function getPriorityEnum(): ?TaskPriority
    {
        return $this->priority !== null ? TaskPriority::tryFrom($this->priority) : null;
    }

    public function setPriority(TaskPriority|string|null $priority): static
    {
        $this->priority = $priority instanceof TaskPriority ? $priority->value : $priority;

        return $this;
    }

    /**
     * @return list<string>|null
     */
    public function getLabels(): ?array
    {
        return $this->labels;
    }

    /**
     * @param list<string>|null $labels
     */
    public function setLabels(?array $labels): static
    {
        $this->labels = $labels;

        return $this;
    }

    public function isCompleted(): bool
    {
        return $this->isCompleted;
    }

    // @mago-expect no-boolean-flag-parameter
    public function setIsCompleted(bool $isCompleted): static
    {
        $this->isCompleted = $isCompleted;

        return $this;
    }
}
