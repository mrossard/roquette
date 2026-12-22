<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity\Embeddable;

use App\Entity\Embeddable\UserBan;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UserBanTest extends TestCase
{
    #[Test]
    public function banAndUnbanLifecycle(): void
    {
        $ban = new UserBan();
        static::assertFalse($ban->isBanned());
        static::assertNull($ban->getBannedAt());
        static::assertNull($ban->getBannedReason());

        $at = new \DateTimeImmutable('2026-12-22 10:00:00');
        $ban->ban('Spam', $at);

        static::assertTrue($ban->isBanned());
        static::assertSame($at, $ban->getBannedAt());
        static::assertSame('Spam', $ban->getBannedReason());

        $ban->unban();
        static::assertFalse($ban->isBanned());
        static::assertNull($ban->getBannedAt());
        static::assertNull($ban->getBannedReason());
    }
}
