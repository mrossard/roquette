<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Channel;
use App\Entity\Message;
use App\Entity\User;
use App\Repository\ChannelRepository;
use App\Repository\MessageRepository;
use App\Repository\UserChannelReadRepository;
use App\Service\CspNonceService;
use App\Service\LinkPreviewService;
use App\Service\MercurePublisher;
use App\Service\SidebarDataProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\RuntimeExtensionInterface;

class AppExtensionRuntime implements RuntimeExtensionInterface, ResetInterface
{
    private ?array $subchannelCache = null;

    private ?int $pendingModerationCount = null;

    /**
     * @var array<int, array<string, bool>>
     */
    private array $channelNotificationsMapByUserId = [];

    public function __construct(
        private readonly LinkPreviewService $linkPreviewService,
        private readonly ChannelRepository $channelRepository,
        private readonly UserChannelReadRepository $ucrRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly MercurePublisher $mercurePublisher,
        private readonly ?MessageRepository $messageRepository = null,
        private readonly ?CspNonceService $cspNonceService = null,
        #[Autowire(lazy: true)]
        private readonly ?SidebarDataProvider $sidebarDataProvider = null,
    ) {}

    public function getCspNonce(): string
    {
        return $this->cspNonceService?->getNonce() ?? '';
    }

    public function getCachedLinkPreview(string $url): ?array
    {
        return $this->linkPreviewService->getCachedPreview($url);
    }

    public function reset(): void
    {
        $this->resetSubchannelCache();
        $this->pendingModerationCount = null;
        $this->channelNotificationsMapByUserId = [];
    }

    public function resetSubchannelCache(): void
    {
        $this->subchannelCache = null;
    }

    public function getSubchannel(Message $message): ?Channel
    {
        $messageId = $message->getId();
        if ($messageId === null) {
            return null;
        }

        if ($this->subchannelCache === null) {
            $this->subchannelCache = [];
            $em = $this->entityManager;
            $messages = $em->getUnitOfWork()->getIdentityMap()[Message::class] ?? [];
            $messageIds = array_keys($messages);

            if ($messageIds !== []) {
                $channels = $this->channelRepository
                    ->createQueryBuilder('c')
                    ->where('c.parentMessage IN (:messageIds)')
                    ->setParameter('messageIds', $messageIds)
                    ->getQuery()
                    ->getResult();

                foreach ($messageIds as $id) {
                    $this->subchannelCache[$id] = null;
                }

                foreach ($channels as $channel) {
                    if ($channel->getParentMessage() === null) {
                        continue;
                    }

                    $this->subchannelCache[$channel->getParentMessage()->getId()] = $channel;
                }
            }
        }

        return $this->subchannelCache[$messageId] ?? null;
    }

    /**
     * @return array{exact: string[], urlpattern: string[]}
     */
    public function getUserMercureTopics(User $user): array
    {
        $exactTopics = [
            $this->mercurePublisher->getUserTopic($user),
            $this->mercurePublisher->getStatusTopic(),
        ];

        if (in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $exactTopics[] = $this->mercurePublisher->getAdminModerationTopic();
        }

        return [
            'exact' => $exactTopics,
            'urlpattern' => [
                $this->mercurePublisher->getPublicChannelsTemplateTopic(),
            ],
        ];
    }

    /**
     * @return array<string, bool>
     */
    public function getUserChannelNotificationsMap(User $user): array
    {
        $userId = $user->getId();
        if ($userId !== null && array_key_exists($userId, $this->channelNotificationsMapByUserId)) {
            return $this->channelNotificationsMapByUserId[$userId];
        }

        $cachedSidebar = $this->sidebarDataProvider?->getCachedSidebarData($user);
        if ($cachedSidebar === null) {
            $map = $this->ucrRepository->getNotificationPreferencesMap($user);
            if ($userId !== null) {
                $this->channelNotificationsMapByUserId[$userId] = $map;
            }

            return $map;
        }

        $map = [];
        $unreadCounts = $cachedSidebar['unreadCounts'];
        foreach ($cachedSidebar['channels'] as $channel) {
            $slug = $channel->getSlug();
            if ($slug === null) {
                continue;
            }
            $channelId = $channel->getId();
            $unread = $channelId !== null ? $unreadCounts[$channelId] ?? null : null;
            $map[$slug] = $unread !== null ? $unread['notificationsEnabled'] : $channel->isDm();
        }

        if ($userId !== null) {
            $this->channelNotificationsMapByUserId[$userId] = $map;
        }

        return $map;
    }

    public function getPendingModerationCount(): int
    {
        if ($this->pendingModerationCount === null) {
            $this->pendingModerationCount = $this->messageRepository?->countPendingModeration() ?? 0;
        }

        return $this->pendingModerationCount;
    }
}
