<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Channel;
use App\Entity\Message;
use App\Entity\User;
use App\Entity\UserChannelRead;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Handles tracking of read status for users in channels.
 */
class ReadTrackingService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {}

    /**
     * Ensures that a UserChannelRead record exists for each of the given channels for the user.
     *
     * @param User $user
     * @param Channel[] $channels
     */
    public function ensureUserChannelReads(User $user, array $channels): void
    {
        $ucrRepo = $this->entityManager->getRepository(UserChannelRead::class);
        $messageRepo = $this->entityManager->getRepository(Message::class);

        $existingReads = $ucrRepo->findBy(['user' => $user]);
        $existingChannelIds = [];
        foreach ($existingReads as $read) {
            $existingChannelIds[$read->getChannel()->getId()] = true;
        }

        $neededIds = [];
        foreach ($channels as $channel) {
            if (array_key_exists($channel->getId(), $existingChannelIds)) {
                continue;
            }

            $neededIds[] = $channel->getId();
        }

        if ($neededIds === []) {
            return;
        }

        $lastMessages = $messageRepo->findLastMessagesForChannels($neededIds);

        foreach ($channels as $channel) {
            if (array_key_exists($channel->getId(), $existingChannelIds)) {
                continue;
            }

            $read = new UserChannelRead();
            $read->setUser($user);
            $read->setChannel($channel);
            $read->setLastReadMessage($lastMessages[$channel->getId()] ?? null);

            $this->entityManager->persist($read);
        }

        $this->entityManager->flush();
    }

    /**
     * Marks a channel as read by updating the UserChannelRead record with the latest message.
     */
    public function markChannelAsRead(
        User $user,
        Channel $channel,
        ?UserChannelRead $existingRead = null,
        ?Message $latestMessage = null,
        bool $hasExistingRead = false,
    ): void {
        $activeRead = $hasExistingRead
            ? $existingRead
            : $this->entityManager
                ->getRepository(UserChannelRead::class)
                ->findOneBy([
                    'user' => $user,
                    'channel' => $channel,
                ]);

        if ($latestMessage === null) {
            $latestMessage = $this->entityManager->getRepository(Message::class)->findOneBy(['channel' => $channel], [
                'id' => 'DESC',
            ]);
        }

        if ($activeRead === null) {
            $activeRead = new UserChannelRead();
            $activeRead->setUser($user);
            $activeRead->setChannel($channel);
            $this->entityManager->persist($activeRead);
            $activeRead->setLastReadMessage($latestMessage);
            $this->entityManager->flush();

            return;
        }

        $currentLastId = $activeRead->getLastReadMessage()?->getId();
        $latestId = $latestMessage?->getId();
        if ($currentLastId !== null && $latestId !== null && $currentLastId === $latestId) {
            return;
        }

        $activeRead->setLastReadMessage($latestMessage);
        $this->entityManager->flush();
    }
}
