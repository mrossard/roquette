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
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\RuntimeExtensionInterface;

class AppExtensionRuntime implements RuntimeExtensionInterface, ResetInterface
{
    private ?array $subchannelCache = null;

    public function __construct(
        private readonly LinkPreviewService $linkPreviewService,
        private readonly ChannelRepository $channelRepository,
        private readonly UserChannelReadRepository $ucrRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly MercurePublisher $mercurePublisher,
        private readonly ?MessageRepository $messageRepository = null,
        private readonly ?CspNonceService $cspNonceService = null,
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

    public function getUserChannelNotificationsMap(User $user): array
    {
        $channels = $this->channelRepository->findAllForUser($user);
        $unreadCounts = $this->ucrRepository->getUnreadCounts($user);

        $map = [];
        foreach ($channels as $channel) {
            $slug = $channel->getSlug();
            $unread = $unreadCounts[$channel->getId()] ?? null;
            $enabled = $unread ? $unread['notificationsEnabled'] : $channel->isDm();
            $map[$slug] = $enabled;
        }

        return $map;
    }

    public function getPendingModerationCount(): int
    {
        return $this->messageRepository?->countPendingModeration() ?? 0;
    }
}
