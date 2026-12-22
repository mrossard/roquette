<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Channel;
use App\Entity\User;
use App\Entity\UserChannelRead;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Common\Collections\Collection;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserChannelRead>
 */
class UserChannelReadRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserChannelRead::class);
    }

    /**
     * Get unread message counts for all channels for a given user.
     * Returns an array mapping channelId to unread message count.
     *
     * @param User $user
     * @return array<int, int>
     */
    public function getUnreadCounts(User $user): array
    {
        $mentionPattern = '%@' . strtolower($user->getUsername()) . '%';

        $qb = $this->createQueryBuilder('ucr');
        $qb
            ->select(
                'c.id as channelId, c.isDm as isDm, COUNT(m.id) as unreadCount, SUM(CASE WHEN LOWER(m.content) LIKE :mentionPattern THEN 1 ELSE 0 END) as mentionCount, ucr.notificationsEnabled as notificationsEnabled',
            )
            ->join('ucr.channel', 'c')
            ->leftJoin(
                'c.messages',
                'm',
                'WITH',
                'm.author != :user AND (ucr.lastReadMessage IS NULL OR m.id > IDENTITY(ucr.lastReadMessage))',
            )
            ->where('ucr.user = :user')
            ->groupBy('c.id', 'c.isDm', 'ucr.notificationsEnabled')
            ->setParameter('user', $user)
            ->setParameter('mentionPattern', $mentionPattern);

        $results = $qb->getQuery()->getResult();

        $counts = [];
        foreach ($results as $row) {
            $notificationsEnabled = $row['notificationsEnabled'];
            if ($notificationsEnabled === null) {
                $notificationsEnabled = (bool) $row['isDm'];
            }
            $counts[(int) $row['channelId']] = [
                'count' => (int) $row['unreadCount'],
                'hasMention' => (int) $row['mentionCount'] > 0,
                'notificationsEnabled' => (bool) $notificationsEnabled,
            ];
        }

        return $counts;
    }

    /**
     * Lightweight scalar lookup of per-channel notification preferences (slug => bool)
     * for pages that do not load the full sidebar (e.g. /admin/*, /account).
     *
     * @return array<string, bool>
     */
    public function getNotificationPreferencesMap(User $user): array
    {
        /** @var list<array{slug: string, isDm: bool, notificationsEnabled: ?bool}> $rows */
        $rows = $this
            ->createQueryBuilder('ucr')
            ->select('c.slug AS slug, c.isDm AS isDm, ucr.notificationsEnabled AS notificationsEnabled')
            ->join('ucr.channel', 'c')
            ->where('ucr.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getArrayResult();

        $map = [];
        foreach ($rows as $row) {
            $map[$row['slug']] = $row['notificationsEnabled'] ?? $row['isDm'];
        }

        return $map;
    }

    /**
     * Batch-load UserChannelRead for all members of a channel in one query.
     *
     * @param Collection<int, User>|User[] $members
     * @return array<int, UserChannelRead> indexed by user id
     */
    public function findByChannelAndUsers(Channel $channel, Collection|array $members): array
    {
        $result = $this
            ->createQueryBuilder('ucr')
            ->where('ucr.channel = :channel')
            ->andWhere('ucr.user IN (:users)')
            ->setParameter('channel', $channel)
            ->setParameter('users', $members)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($result as $ucr) {
            $indexed[$ucr->getUser()->getId()] = $ucr;
        }

        return $indexed;
    }

    /**
     * Get aggregated unread message counts per workspace for a given user.
     * Returns an array mapping workspaceId => total unread messages count.
     *
     * @return array<int, int>
     */
    public function getUnreadCountsByWorkspace(User $user): array
    {
        $qb = $this->createQueryBuilder('ucr');
        $qb
            ->select('IDENTITY(c.workspace) as workspaceId, COUNT(m.id) as unreadCount')
            ->join('ucr.channel', 'c')
            ->leftJoin(
                'c.messages',
                'm',
                'WITH',
                'm.author != :user AND (ucr.lastReadMessage IS NULL OR m.id > IDENTITY(ucr.lastReadMessage))',
            )
            ->where('ucr.user = :user')
            ->andWhere('c.workspace IS NOT NULL')
            ->groupBy('c.workspace')
            ->setParameter('user', $user);

        /** @var list<array{workspaceId: ?int, unreadCount: int|string}> $results */
        $results = $qb->getQuery()->getResult();

        $counts = [];
        foreach ($results as $row) {
            if ($row['workspaceId'] === null) {
                continue;
            }

            $counts[$row['workspaceId']] = (int) $row['unreadCount'];
        }

        return $counts;
    }
}
