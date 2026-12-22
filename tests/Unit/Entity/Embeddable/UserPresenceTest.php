<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity\Embeddable;

use App\Entity\Embeddable\UserPresence;
use App\Enum\UserPresenceStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UserPresenceTest extends TestCase
{
    #[Test]
    public function calculatesOnlineOfflineAndOverrides(): void
    {
        $presence = new UserPresence();
        static::assertSame('offline', $presence->getStatus());
        static::assertSame(UserPresenceStatus::OFFLINE, $presence->getStatusEnum());
        static::assertSame('status.offline', $presence->getStatusLabel());

        $presence->setLastActiveAt(new \DateTimeImmutable('-60 seconds'));
        static::assertSame('online', $presence->getStatus());
        static::assertSame('status.online', $presence->getStatusLabel());

        $presence->setLastActiveAt(new \DateTimeImmutable('-600 seconds'));
        static::assertSame('offline', $presence->getStatus());

        $presence->setStatusOverride(UserPresenceStatus::BUSY);
        static::assertSame('busy', $presence->getStatus());
        static::assertSame(UserPresenceStatus::BUSY, $presence->getStatusOverrideEnum());
        static::assertSame('status.busy', $presence->getStatusLabel());

        $presence->setStatusOverride(UserPresenceStatus::AUTO);
        static::assertSame('offline', $presence->getStatus());
    }
}
