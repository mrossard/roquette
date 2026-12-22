<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity\Embeddable;

use App\Entity\Embeddable\MessageModeration;
use App\Enum\ModerationStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MessageModerationTest extends TestCase
{
    #[Test]
    public function defaultsAreCleanAndNotFlagged(): void
    {
        $moderation = new MessageModeration();

        static::assertNull($moderation->getModerationStatus());
        static::assertNull($moderation->getStatusEnum());
        static::assertTrue($moderation->isClean());
        static::assertFalse($moderation->isFlagged());
    }

    #[Test]
    public function acceptsEnumAndStringStatuses(): void
    {
        $moderation = new MessageModeration()
            ->setModerationStatus(ModerationStatus::FLAGGED)
            ->setModerationReason('Toxic content')
            ->setOriginalContent('bad text');

        static::assertSame('flagged', $moderation->getModerationStatus());
        static::assertSame(ModerationStatus::FLAGGED, $moderation->getStatusEnum());
        static::assertTrue($moderation->isFlagged());
        static::assertFalse($moderation->isClean());
        static::assertSame('Toxic content', $moderation->getModerationReason());
        static::assertSame('bad text', $moderation->getOriginalContent());

        $moderation->setModerationStatus('clean');
        static::assertTrue($moderation->isClean());
        static::assertFalse($moderation->isFlagged());
        static::assertSame(ModerationStatus::CLEAN, $moderation->getStatusEnum());
    }
}
