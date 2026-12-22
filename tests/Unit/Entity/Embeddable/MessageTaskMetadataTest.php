<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity\Embeddable;

use App\Entity\Embeddable\MessageTaskMetadata;
use App\Enum\TaskPriority;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MessageTaskMetadataTest extends TestCase
{
    #[Test]
    public function defaultsAreUnsetAndIncomplete(): void
    {
        $meta = new MessageTaskMetadata();

        static::assertNull($meta->getDueAt());
        static::assertNull($meta->getPriority());
        static::assertNull($meta->getPriorityEnum());
        static::assertNull($meta->getLabels());
        static::assertFalse($meta->isCompleted());
    }

    #[Test]
    public function priorityEnumLabelsAndCompletionWork(): void
    {
        $due = new \DateTimeImmutable('2026-12-31 12:00:00');
        $meta = new MessageTaskMetadata()
            ->setDueAt($due)
            ->setPriority(TaskPriority::URGENT)
            ->setLabels(['backend', 'security'])
            ->setIsCompleted(true);

        static::assertSame($due, $meta->getDueAt());
        static::assertSame('urgent', $meta->getPriority());
        static::assertSame(TaskPriority::URGENT, $meta->getPriorityEnum());
        static::assertSame(['backend', 'security'], $meta->getLabels());
        static::assertTrue($meta->isCompleted());
    }
}
