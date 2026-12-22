<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Channel;
use App\Entity\User;
use App\Entity\UserChannelRead;
use App\Repository\ChannelRepository;
use App\Repository\InvitationRepository;
use App\Repository\MessageRepository;
use App\Repository\WorkspaceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;

class SidebarDataProvider implements ResetInterface
{
    /**
     * @var array<int, array{
     *     channels: list<Channel>,
     *     workspaces: list<\App\Entity\Workspace>,
     *     pendingInvitations: list<\App\Entity\Invitation>,
     *     unreadCounts: array<int, array{count: int, hasMention: bool, notificationsEnabled: bool}>,
     *     workspaceUnreadCounts: array<int, int>,
     *     subChannelsByParent: array<int, list<Channel>>,
     *     lastMessages: array<int, \App\Entity\Message>,
     * }>
     */
    private array $cacheByUserId = [];

    public function __construct(
        private readonly ChannelRepository $channelRepository,
        private readonly WorkspaceRepository $workspaceRepository,
        private readonly InvitationRepository $invitationRepository,
        private readonly MessageRepository $messageRepository,
        private readonly SubChannelManager $subChannelManager,
        private readonly EntityManagerInterface $entityManager,
        private readonly ReadTrackingService $readTrackingService,
    ) {}

    public function reset(): void
    {
        $this->cacheByUserId = [];
    }

    /**
     * Returns already-computed sidebar data for the user in the current request, or null if not yet loaded.
     *
     * @return array{
     *     channels: list<Channel>,
     *     workspaces: list<\App\Entity\Workspace>,
     *     pendingInvitations: list<\App\Entity\Invitation>,
     *     unreadCounts: array<int, array{count: int, hasMention: bool, notificationsEnabled: bool}>,
     *     workspaceUnreadCounts: array<int, int>,
     *     subChannelsByParent: array<int, list<Channel>>,
     *     lastMessages: array<int, \App\Entity\Message>,
     * }|null
     */
    public function getCachedSidebarData(User $user): ?array
    {
        $userId = $user->getId();
        if ($userId === null) {
            return null;
        }

        return $this->cacheByUserId[$userId] ?? null;
    }

    /**
     * Updates the intra-request cached unread counters after marking a channel as read,
     * avoiding a second full sidebar query sequence in the same HTTP request.
     */
    public function markChannelReadInCache(User $user, Channel $channel): void
    {
        $userId = $user->getId();
        $channelId = $channel->getId();
        if ($userId === null || $channelId === null || !array_key_exists($userId, $this->cacheByUserId)) {
            return;
        }

        $data = $this->cacheByUserId[$userId];
        $unreadCounts = $data['unreadCounts'];
        if (array_key_exists($channelId, $unreadCounts)) {
            $unreadCounts[$channelId]['count'] = 0;
            $unreadCounts[$channelId]['hasMention'] = false;
            $data['unreadCounts'] = $unreadCounts;
            $data['workspaceUnreadCounts'] = $this->computeWorkspaceUnreadCounts($data['channels'], $unreadCounts);
            $this->cacheByUserId[$userId] = $data;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getSidebarData(User $user): array
    {
        $userId = $user->getId();
        if ($userId !== null && array_key_exists($userId, $this->cacheByUserId)) {
            return $this->cacheByUserId[$userId];
        }

        $channels = $this->channelRepository->findAllForUser($user);
        $this->readTrackingService->ensureUserChannelReads($user, $channels);

        $workspaces = $this->workspaceRepository->findAllForUser($user);
        $pendingInvitations = $this->invitationRepository->findPendingForUser($user);

        /** @var \App\Repository\UserChannelReadRepository $ucrRepo */
        $ucrRepo = $this->entityManager->getRepository(UserChannelRead::class);
        /** @var array<int, array{count: int, hasMention: bool, notificationsEnabled: bool}> $unreadCounts */
        $unreadCounts = $ucrRepo->getUnreadCounts($user);

        $workspaceUnreadCounts = $this->computeWorkspaceUnreadCounts($channels, $unreadCounts);
        /** @var array<int, list<Channel>> $subChannelsByParent */
        $subChannelsByParent = $this->subChannelManager->buildSubChannelsByParent($channels);

        $channelIds = array_map(static fn(Channel $c): ?int => $c->getId(), $channels);
        /** @var array<int, \App\Entity\Message> $lastMessages */
        $lastMessages = $this->messageRepository->findLastMessagesForChannels($channelIds);

        $data = [
            'channels' => array_values($channels),
            'workspaces' => array_values($workspaces),
            'pendingInvitations' => array_values($pendingInvitations),
            'unreadCounts' => $unreadCounts,
            'workspaceUnreadCounts' => $workspaceUnreadCounts,
            'subChannelsByParent' => $subChannelsByParent,
            'lastMessages' => $lastMessages,
        ];

        if ($userId !== null) {
            $this->cacheByUserId[$userId] = $data;
        }

        return $data;
    }

    /**
     * @param Channel[] $channels
     * @param array<int, array{count: int, hasMention: bool, notificationsEnabled?: bool}> $unreadCounts
     * @return array<int, int>
     */
    public function computeWorkspaceUnreadCounts(array $channels, array $unreadCounts): array
    {
        $workspaceUnreadCounts = [];
        $processedChannelIds = [];
        foreach ($channels as $ch) {
            $chId = $ch->getId();
            if ($chId !== null && array_key_exists($chId, $processedChannelIds)) {
                continue;
            }
            if ($chId !== null) {
                $processedChannelIds[$chId] = true;
            }

            $ws = $ch->getWorkspace();
            if (!$ws) {
                continue;
            }
            $wsId = $ws->getId();
            if (!array_key_exists($wsId, $workspaceUnreadCounts)) {
                $workspaceUnreadCounts[$wsId] = 0;
            }
            $workspaceUnreadCounts[$wsId] += $unreadCounts[$ch->getId()]['count'] ?? 0;
        }

        return $workspaceUnreadCounts;
    }
}
