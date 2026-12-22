<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity\Embeddable;

use App\Entity\Embeddable\MessageAttachment;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MessageAttachmentTest extends TestCase
{
    #[Test]
    public function defaultsHaveNoAttachment(): void
    {
        $attachment = new MessageAttachment();

        static::assertFalse($attachment->hasAttachment());
        static::assertNull($attachment->getFileName());
        static::assertNull($attachment->getFilePath());
        static::assertNull($attachment->getFileSize());
        static::assertNull($attachment->getMimeType());
        static::assertNull($attachment->getVirusScanStatus());
    }

    #[Test]
    public function gettersAndSettersRoundTrip(): void
    {
        $attachment = new MessageAttachment()
            ->setFileName('report.pdf')
            ->setFilePath('uploads/2026/report.pdf')
            ->setFileSize(2048)
            ->setMimeType('application/pdf')
            ->setVirusScanStatus('clean');

        static::assertTrue($attachment->hasAttachment());
        static::assertSame('report.pdf', $attachment->getFileName());
        static::assertSame('uploads/2026/report.pdf', $attachment->getFilePath());
        static::assertSame(2048, $attachment->getFileSize());
        static::assertSame('application/pdf', $attachment->getMimeType());
        static::assertSame('clean', $attachment->getVirusScanStatus());
    }

    #[Test]
    public function emptyFilePathCountsAsNoAttachment(): void
    {
        $attachment = new MessageAttachment()->setFilePath('');

        static::assertFalse($attachment->hasAttachment());
    }
}
