<?php

declare(strict_types=1);

namespace App\Tests\Unit\MessageHandler;

use App\Entity\Channel;
use App\Entity\Message;
use App\Message\ScanFileMessage;
use App\MessageHandler\ScanFileMessageHandler;
use App\Repository\MessageRepository;
use App\Service\ClamavService;
use App\Service\FileUploadService;
use App\Service\MessageBroadcaster;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class ScanFileMessageHandlerTest extends TestCase
{
    public function testInvokeProcessesCleanFile(): void
    {
        $messageRepository = $this->createMock(MessageRepository::class);
        $fileUploadService = $this->createMock(FileUploadService::class);
        $clamavService = $this->createMock(ClamavService::class);
        $em = $this->createMock(EntityManagerInterface::class);
        $messageBroadcaster = $this->createMock(MessageBroadcaster::class);
        $logger = $this->createMock(LoggerInterface::class);

        $channel = $this->createMock(Channel::class);
        $channel->method('getSlug')->willReturn('general');

        $dbMessage = $this->createMock(Message::class);
        $dbMessage->method('getFilePath')->willReturn('test.jpg');
        $dbMessage->method('getFileName')->willReturn('test.jpg');
        $dbMessage->method('getChannel')->willReturn($channel);

        $messageRepository->expects($this->once())->method('find')->with(42)->willReturn($dbMessage);
        $fileUploadService->expects($this->once())->method('exists')->with('test.jpg')->willReturn(true);

        $stream = fopen('php://memory', 'r+');
        $fileUploadService->expects($this->once())->method('readStream')->with('test.jpg')->willReturn($stream);

        $clamavService->method('scanStream')->willReturn(true);

        // Expectations
        $dbMessage->expects($this->once())->method('setVirusScanStatus')->with('clean');
        $em->expects($this->once())->method('flush');

        $messageBroadcaster->expects($this->once())->method('broadcastMessageUpdate')->with($dbMessage);

        $handler = new ScanFileMessageHandler(
            $messageRepository,
            $fileUploadService,
            $clamavService,
            $em,
            $messageBroadcaster,
            $logger,
        );

        $handler(new ScanFileMessage(42));
    }

    public function testInvokeDeletesInfectedFile(): void
    {
        $messageRepository = $this->createMock(MessageRepository::class);
        $fileUploadService = $this->createMock(FileUploadService::class);
        $clamavService = $this->createMock(ClamavService::class);
        $em = $this->createMock(EntityManagerInterface::class);
        $messageBroadcaster = $this->createMock(MessageBroadcaster::class);
        $logger = $this->createMock(LoggerInterface::class);

        $channel = $this->createMock(Channel::class);
        $channel->method('getSlug')->willReturn('general');

        $dbMessage = $this->createMock(Message::class);
        $dbMessage->method('getFilePath')->willReturn('virus.jpg');
        $dbMessage->method('getFileName')->willReturn('virus.jpg');
        $dbMessage->method('getChannel')->willReturn($channel);

        $messageRepository->expects($this->once())->method('find')->with(42)->willReturn($dbMessage);
        $fileUploadService->expects($this->once())->method('exists')->with('virus.jpg')->willReturn(true);

        $stream = fopen('php://memory', 'r+');
        $fileUploadService->expects($this->once())->method('readStream')->with('virus.jpg')->willReturn($stream);

        $clamavService->method('scanStream')->willReturn(false);

        // Expectations
        $dbMessage->expects($this->once())->method('setVirusScanStatus')->with('infected');
        $fileUploadService->expects($this->once())->method('delete')->with('virus.jpg');
        $em->expects($this->once())->method('flush');

        $messageBroadcaster->expects($this->once())->method('broadcastMessageUpdate')->with($dbMessage);

        $handler = new ScanFileMessageHandler(
            $messageRepository,
            $fileUploadService,
            $clamavService,
            $em,
            $messageBroadcaster,
            $logger,
        );

        $handler(new ScanFileMessage(42));
    }

    public function testInvokeReThrowsExceptionOnScanFailure(): void
    {
        $messageRepository = $this->createMock(MessageRepository::class);
        $fileUploadService = $this->createMock(FileUploadService::class);
        $clamavService = $this->createMock(ClamavService::class);
        $em = $this->createMock(EntityManagerInterface::class);
        $messageBroadcaster = $this->createMock(MessageBroadcaster::class);
        $logger = $this->createMock(LoggerInterface::class);

        $channel = $this->createMock(Channel::class);
        $channel->method('getSlug')->willReturn('general');

        $dbMessage = $this->createMock(Message::class);
        $dbMessage->method('getFilePath')->willReturn('test.jpg');
        $dbMessage->method('getFileName')->willReturn('test.jpg');
        $dbMessage->method('getChannel')->willReturn($channel);

        $messageRepository->expects($this->once())->method('find')->with(42)->willReturn($dbMessage);
        $fileUploadService->expects($this->once())->method('exists')->with('test.jpg')->willReturn(true);

        $stream = fopen('php://memory', 'r+');
        $fileUploadService->expects($this->once())->method('readStream')->with('test.jpg')->willReturn($stream);

        $clamavService->method('scanStream')->willThrowException(new \RuntimeException('Connection timeout to ClamAV'));

        // It should record failed, flush, broadcast, and re-throw
        $dbMessage->expects($this->once())->method('setVirusScanStatus')->with('failed');
        $em->expects($this->once())->method('flush');
        $messageBroadcaster->expects($this->once())->method('broadcastMessageUpdate')->with($dbMessage);

        $handler = new ScanFileMessageHandler(
            $messageRepository,
            $fileUploadService,
            $clamavService,
            $em,
            $messageBroadcaster,
            $logger,
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Connection timeout to ClamAV');

        $handler(new ScanFileMessage(42));
    }
}

