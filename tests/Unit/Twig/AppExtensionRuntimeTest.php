<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Entity\Channel;
use App\Entity\Message;
use App\Entity\User;
use App\Repository\ChannelRepository;
use App\Repository\MessageRepository;
use App\Repository\UserChannelReadRepository;
use App\Service\LinkPreviewService;
use App\Service\MercurePublisher;
use App\Service\SidebarDataProvider;
use App\Twig\AppExtensionRuntime;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AllowMockObjectsWithoutExpectations]
class AppExtensionRuntimeTest extends TestCase
{
    private AppExtensionRuntime $runtime;
    private ChannelRepository&MockObject $channelRepository;
    private UserChannelReadRepository&MockObject $ucrRepository;
    private EntityManagerInterface&MockObject $entityManager;
    private LinkPreviewService&MockObject $linkPreviewService;
    private MessageRepository&MockObject $messageRepository;

    protected function setUp(): void
    {
        $this->channelRepository = $this->createMock(ChannelRepository::class);
        $this->ucrRepository = $this->createMock(UserChannelReadRepository::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->linkPreviewService = $this->createMock(LinkPreviewService::class);
        $this->messageRepository = $this->createMock(MessageRepository::class);

        $translator = $this->createMock(TranslatorInterface::class);
        $bus = $this->createMock(\Symfony\Component\Messenger\MessageBusInterface::class);
        $mercurePublisher = new MercurePublisher($bus, 'roquette', $translator);

        $this->runtime = new AppExtensionRuntime(
            $this->linkPreviewService,
            $this->channelRepository,
            $this->ucrRepository,
            $this->entityManager,
            $mercurePublisher,
            $this->messageRepository,
        );
    }

    #[Test]
    public function getSubchannelDoesNotCrashWithoutManagedMessages(): void
    {
        $message = $this->createMock(Message::class);
        $message->method('getId')->willReturn(1);

        $uow = $this->createMock(UnitOfWork::class);
        $uow->method('getIdentityMap')->willReturn([Message::class => [$message]]);

        $this->entityManager->method('getUnitOfWork')->willReturn($uow);

        $query = $this->createMock(\Doctrine\ORM\Query::class);
        $query->method('getResult')->willReturn([]);
        $queryBuilder = $this->createMock(\Doctrine\ORM\QueryBuilder::class);
        $queryBuilder->method('where')->willReturnSelf();
        $queryBuilder->method('setParameter')->willReturnSelf();
        $queryBuilder->method('getQuery')->willReturn($query);
        $this->channelRepository->method('createQueryBuilder')->willReturn($queryBuilder);

        static::assertNull($this->runtime->getSubchannel($message));
    }

    #[Test]
    public function getSubchannelReturnsNullWhenMessageIdIsNull(): void
    {
        $message = $this->createMock(Message::class);
        $message->method('getId')->willReturn(null);

        static::assertNull($this->runtime->getSubchannel($message));
    }

    #[Test]
    public function getUserMercureTopicsIncludesAdminModerationTopicForAdmins(): void
    {
        $adminUser = $this->createMock(User::class);
        $adminUser->method('getUsername')->willReturn('admin');
        $adminUser->method('getRoles')->willReturn(['ROLE_USER', 'ROLE_ADMIN']);

        $topics = $this->runtime->getUserMercureTopics($adminUser);

        static::assertContains('roquette/users/admin', $topics['exact']);
        static::assertContains('roquette/users/status', $topics['exact']);
        static::assertContains('roquette/admin/moderation', $topics['exact']);
        static::assertContains('roquette/public/:slug', $topics['urlpattern']);
    }

    #[Test]
    public function getUserMercureTopicsExcludesAdminModerationTopicForStandardUsers(): void
    {
        $user = $this->createMock(User::class);
        $user->method('getUsername')->willReturn('regular');
        $user->method('getRoles')->willReturn(['ROLE_USER']);

        $topics = $this->runtime->getUserMercureTopics($user);

        static::assertContains('roquette/users/regular', $topics['exact']);
        static::assertContains('roquette/users/status', $topics['exact']);
        static::assertNotContains('roquette/admin/moderation', $topics['exact']);
        static::assertContains('roquette/public/:slug', $topics['urlpattern']);
    }

    #[Test]
    public function getUserChannelNotificationsMapFallsBackToLightweightScalarQuery(): void
    {
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn(5);

        $this->ucrRepository
            ->expects(self::once())
            ->method('getNotificationPreferencesMap')
            ->with($user)
            ->willReturn([
                'general' => true,
                'dm-1-2' => false,
            ]);

        $map = $this->runtime->getUserChannelNotificationsMap($user);
        // Second call in same request hits intra-request cache
        $mapAgain = $this->runtime->getUserChannelNotificationsMap($user);

        static::assertSame(['general' => true, 'dm-1-2' => false], $map);
        static::assertSame($map, $mapAgain);
    }

    #[Test]
    public function getUserChannelNotificationsMapReusesCachedSidebarDataWithoutQueryingDb(): void
    {
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn(9);

        $channel1 = $this->createMock(Channel::class);
        $channel1->method('getId')->willReturn(1);
        $channel1->method('getSlug')->willReturn('general');
        $channel1->method('isDm')->willReturn(false);

        $channel2 = $this->createMock(Channel::class);
        $channel2->method('getId')->willReturn(2);
        $channel2->method('getSlug')->willReturn('dm-1-2');
        $channel2->method('isDm')->willReturn(true);

        $sidebarProvider = $this->createMock(SidebarDataProvider::class);
        $sidebarProvider
            ->expects(self::once())
            ->method('getCachedSidebarData')
            ->with($user)
            ->willReturn([
                'channels' => [$channel1, $channel2],
                'unreadCounts' => [
                    1 => ['count' => 0, 'hasMention' => false, 'notificationsEnabled' => true],
                    2 => ['count' => 0, 'hasMention' => false, 'notificationsEnabled' => false],
                ],
            ]);

        $this->ucrRepository->expects(self::never())->method('getNotificationPreferencesMap');

        $translator = $this->createMock(TranslatorInterface::class);
        $bus = $this->createMock(\Symfony\Component\Messenger\MessageBusInterface::class);
        $mercurePublisher = new MercurePublisher($bus, 'roquette', $translator);

        $runtimeWithSidebar = new AppExtensionRuntime(
            $this->linkPreviewService,
            $this->channelRepository,
            $this->ucrRepository,
            $this->entityManager,
            $mercurePublisher,
            $this->messageRepository,
            null,
            $sidebarProvider,
        );

        static::assertSame(
            ['general' => true, 'dm-1-2' => false],
            $runtimeWithSidebar->getUserChannelNotificationsMap($user),
        );
    }

    #[Test]
    public function getPendingModerationCountMemoizesAndResets(): void
    {
        $this->messageRepository->expects(self::exactly(2))->method('countPendingModeration')->willReturn(5);

        static::assertSame(5, $this->runtime->getPendingModerationCount());
        static::assertSame(5, $this->runtime->getPendingModerationCount());

        $this->runtime->reset();
        static::assertSame(5, $this->runtime->getPendingModerationCount());
    }

    #[Test]
    public function getCachedLinkPreviewDelegatesToService(): void
    {
        $this->linkPreviewService
            ->expects(self::once())
            ->method('getCachedPreview')
            ->with('https://example.com')
            ->willReturn(['title' => 'Example']);

        static::assertSame(['title' => 'Example'], $this->runtime->getCachedLinkPreview('https://example.com'));
    }

    #[Test]
    public function resetClearsSubchannelCacheBetweenRequests(): void
    {
        $message = $this->createMock(Message::class);
        $message->method('getId')->willReturn(1);

        $uow = $this->createMock(UnitOfWork::class);
        $uow->method('getIdentityMap')->willReturn([Message::class => [1 => $message]]);
        $this->entityManager->method('getUnitOfWork')->willReturn($uow);

        $query = $this->createMock(\Doctrine\ORM\Query::class);
        $query->method('getResult')->willReturn([]);
        $queryBuilder = $this->createMock(\Doctrine\ORM\QueryBuilder::class);
        $queryBuilder->method('where')->willReturnSelf();
        $queryBuilder->method('setParameter')->willReturnSelf();
        $queryBuilder->method('getQuery')->willReturn($query);

        $this->channelRepository->expects(self::exactly(2))->method('createQueryBuilder')->willReturn($queryBuilder);

        $this->runtime->getSubchannel($message);
        $this->runtime->getSubchannel($message);
        $this->runtime->reset();
        $this->runtime->getSubchannel($message);
    }
}
