<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\AuditLog;
use App\Entity\Channel;
use App\Entity\User;
use App\Enum\AuditAction;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[AllowMockObjectsWithoutExpectations]
class ChannelControllerTest extends WebTestCase
{
    private EntityManagerInterface $entityManager;
    private KernelBrowser $client;
    private User $testUser;
    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $container = $this->client->getContainer();
        $this->entityManager = $container->get('doctrine')->getManager();

        $this->cleanup();

        // Create a test user
        $user = new User();
        $user->setUsername('test_channel_user');
        $user->setRoles(['ROLE_USER']);

        $passwordHasher = $container->get('security.user_password_hasher');
        $user->setPassword($passwordHasher->hashPassword($user, 'password123'));

        $this->entityManager->persist($user);

        // Create a test channel
        $channel = new Channel();
        $channel->setName('Test Channel Fav');
        $channel->setSlug('test-channel-fav');
        $channel->setCreator($user);
        $channel->addMember($user);

        $this->entityManager->persist($channel);
        $this->entityManager->flush();

        $this->testUser = $user;
        $this->channel = $channel;
        $this->client->loginUser($user);
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $this->entityManager = $this->client->getContainer()->get('doctrine')->getManager();
        $this->entityManager->clear();

        $userRepository = $this->entityManager->getRepository(User::class);
        $users = array_merge(
            $userRepository->findBy(['username' => 'test_channel_user']),
            $userRepository->findBy(['username' => 'test_channel_user_2']),
            $userRepository->findBy(['username' => 'dm_target_user']),
        );

        $channelRepository = $this->entityManager->getRepository(Channel::class);
        $channels = array_merge(
            $channelRepository->findBy(['slug' => 'test-channel-fav']),
            $channelRepository->findBy(['slug' => 'unique-edit-channel-name']),
            $channelRepository->findBy(['slug' => 'test-public-leave']),
            $channelRepository
                ->createQueryBuilder('c')
                ->where('c.slug LIKE :dmPrefix')
                ->setParameter('dmPrefix', 'dm-%')
                ->getQuery()
                ->getResult(),
        );

        $ucrRepo = $this->entityManager->getRepository(\App\Entity\UserChannelRead::class);
        foreach ($ucrRepo->findAll() as $ucr) {
            $this->entityManager->remove($ucr);
        }
        $this->entityManager->flush();

        $messageRepository = $this->entityManager->getRepository(\App\Entity\Message::class);
        foreach ($channels as $channel) {
            $messages = $messageRepository->findBy(['channel' => $channel]);
            foreach ($messages as $message) {
                $this->entityManager->remove($message);
            }
        }
        $this->entityManager->flush();

        foreach ($channels as $channel) {
            $this->entityManager->remove($channel);
        }

        foreach ($users as $user) {
            $this->entityManager->remove($user);
        }

        $exportRepo = $this->entityManager->getRepository(\App\Entity\ChannelExport::class);
        foreach ($exportRepo->findAll() as $export) {
            $this->entityManager->remove($export);
        }

        $this->entityManager->flush();
    }

    #[Test]
    public function testToggleFavoriteChannel(): void
    {
        // 1. Initially it should not be favorite
        static::assertFalse($this->testUser->isChannelFavorite($this->channel));

        // 2. Send request to favorite
        $this->client->request('POST', sprintf('/channels/%s/favorite', $this->channel->getSlug()));

        $this->assertResponseStatusCodeSame(204);
        $this->assertResponseHasHeader('HX-Refresh');

        // Reload user from database
        $this->entityManager->clear();
        $user = $this->entityManager->getRepository(User::class)->find($this->testUser->getId());
        $channel = $this->entityManager->getRepository(Channel::class)->find($this->channel->getId());
        static::assertTrue($user->isChannelFavorite($channel));

        // 3. Send request to unfavorite
        $this->client->request('POST', sprintf('/channels/%s/favorite', $this->channel->getSlug()));

        $this->assertResponseStatusCodeSame(204);
        $this->assertResponseHasHeader('HX-Refresh');

        // Reload user again
        $this->entityManager->clear();
        $user = $this->entityManager->getRepository(User::class)->find($this->testUser->getId());
        static::assertFalse($user->isChannelFavorite($channel));
    }

    #[Test]
    public function testToggleFavoriteChannelHtmx(): void
    {
        // 1. Initially it should not be favorite
        static::assertFalse($this->testUser->isChannelFavorite($this->channel));

        // 2. Send request to favorite with HTMX headers
        $this->client->request(
            'POST',
            sprintf('/channels/%s/favorite', $this->channel->getSlug()),
            [],
            [],
            [
                'HTTP_HX-Request' => 'true',
                'HTTP_HX-Current-URL' => sprintf('http://localhost/channels/%s', $this->channel->getSlug()),
            ],
        );

        $this->assertResponseIsSuccessful();
        $responseContent = $this->client->getResponse()->getContent();
        static::assertStringContainsString('id="sidebar-panel"', $responseContent);
        static::assertStringContainsString('hx-swap-oob="true"', $responseContent);
        static::assertStringContainsString('id="btn-favorite-toggle"', $responseContent);

        // Reload user from database
        $this->entityManager->clear();
        $user = $this->entityManager->getRepository(User::class)->find($this->testUser->getId());
        $channel = $this->entityManager->getRepository(Channel::class)->find($this->channel->getId());
        static::assertTrue($user->isChannelFavorite($channel));
    }

    #[Test]
    public function testUpdateRetention(): void
    {
        // Creator updates retention to 3 months
        $this->client->request('POST', sprintf('/channels/%s/retention', $this->channel->getSlug()), [
            'messageRetentionMonths' => '3',
        ]);

        $this->assertResponseStatusCodeSame(204);
        $this->assertResponseHasHeader('HX-Refresh');

        $this->entityManager->clear();
        $channel = $this->entityManager->getRepository(Channel::class)->find($this->channel->getId());
        static::assertSame(3, $channel->getMessageRetentionMonths());

        // Update to "sans limite" (0)
        $this->client->request('POST', sprintf('/channels/%s/retention', $this->channel->getSlug()), [
            'messageRetentionMonths' => '0',
        ]);

        $this->assertResponseStatusCodeSame(204);
        $this->assertResponseHasHeader('HX-Refresh');

        $this->entityManager->clear();
        $channel = $this->entityManager->getRepository(Channel::class)->find($this->channel->getId());
        static::assertNull($channel->getMessageRetentionMonths());
    }

    #[Test]
    public function testUpdateRetentionAccessDeniedForNonCreator(): void
    {
        // Create another user
        $container = $this->client->getContainer();
        $user2 = new User();
        $user2->setUsername('test_channel_user_2');
        $user2->setRoles(['ROLE_USER']);
        $passwordHasher = $container->get('security.user_password_hasher');
        $user2->setPassword($passwordHasher->hashPassword($user2, 'password123'));
        $this->entityManager->persist($user2);
        $this->entityManager->flush();

        // Login as the other user
        $this->client->loginUser($user2);

        // Attempt to update retention of channel created by user 1
        $this->client->request('POST', sprintf('/channels/%s/retention', $this->channel->getSlug()), [
            'messageRetentionMonths' => '3',
        ]);

        $this->assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function testEditChannel(): void
    {
        $this->client->request('POST', sprintf('/channels/%s/edit', $this->channel->getSlug()), [
            'name' => 'Unique Edit Channel Name',
            'description' => 'Nouvelle Description',
            'messageRetentionMonths' => '12',
        ]);

        $this->assertResponseRedirects('/channels/unique-edit-channel-name');

        $this->entityManager->clear();
        $channel = $this->entityManager->getRepository(Channel::class)->find($this->channel->getId());
        static::assertSame('Unique Edit Channel Name', $channel->getName());
        static::assertSame('unique-edit-channel-name', $channel->getSlug());
        static::assertSame('Nouvelle Description', $channel->getDescription());
        static::assertSame(12, $channel->getMessageRetentionMonths());
    }

    #[Test]
    public function testEditChannelToggleAiModeration(): void
    {
        static::assertTrue($this->channel->isAiModerationEnabled());

        // 1. Disable AI moderation
        $this->client->request('POST', sprintf('/channels/%s/edit', $this->channel->getSlug()), [
            'name' => $this->channel->getName(),
            'description' => 'AI moderation disabled',
            'messageRetentionMonths' => '6',
        ]);

        $this->assertResponseRedirects(sprintf('/channels/%s', $this->channel->getSlug()));

        $this->entityManager->clear();
        $channel = $this->entityManager->getRepository(Channel::class)->find($this->channel->getId());
        static::assertFalse($channel->isAiModerationEnabled());

        // 2. Re-enable AI moderation
        $this->client->request('POST', sprintf('/channels/%s/edit', $this->channel->getSlug()), [
            'name' => $this->channel->getName(),
            'description' => 'AI moderation enabled',
            'messageRetentionMonths' => '6',
            'aiModerationEnabled' => '1',
        ]);

        $this->assertResponseRedirects(sprintf('/channels/%s', $this->channel->getSlug()));

        $this->entityManager->clear();
        $channel = $this->entityManager->getRepository(Channel::class)->find($this->channel->getId());
        static::assertTrue($channel->isAiModerationEnabled());
    }

    #[Test]
    public function testEditModalDisplaysAiModerationCheckbox(): void
    {
        $this->client->request('GET', sprintf('/channels/%s/edit-modal', $this->channel->getSlug()));
        $this->assertResponseIsSuccessful();

        $content = $this->client->getResponse()->getContent();
        static::assertStringContainsString('name="aiModerationEnabled"', $content);
        static::assertStringContainsString('checked', $content);

        // Disable and verify modal reflects unchecked status
        $this->channel->setAiModerationEnabled(false);
        $this->entityManager->flush();

        $this->client->request('GET', sprintf('/channels/%s/edit-modal', $this->channel->getSlug()));
        $this->assertResponseIsSuccessful();

        $crawler = $this->client->getCrawler();
        $checkbox = $crawler->filter('input#edit-modal-aiModerationEnabled');
        static::assertCount(1, $checkbox);
        static::assertNull($checkbox->attr('checked'));
    }

    #[Test]
    public function testEditChannelToUnlimitedRetention(): void
    {
        $this->client->request('POST', sprintf('/channels/%s/edit', $this->channel->getSlug()), [
            'name' => 'Unlimited Edit Channel Name',
            'description' => 'Unlimited retention',
            'messageRetentionMonths' => '0',
        ]);

        $this->assertResponseRedirects('/channels/unlimited-edit-channel-name');

        $this->entityManager->clear();
        $channel = $this->entityManager->getRepository(Channel::class)->find($this->channel->getId());
        static::assertNull($channel->getMessageRetentionMonths());
    }

    #[Test]
    public function testCreateChannelWithUnlimitedRetention(): void
    {
        $this->client->request('POST', '/channels/create', [
            'name' => 'Unlimited Create Channel',
            'description' => 'Channel with unlimited retention',
            'messageRetentionMonths' => '0',
        ]);

        $this->assertResponseRedirects('/channels/unlimited-create-channel');

        $this->entityManager->clear();
        $channel = $this->entityManager
            ->getRepository(Channel::class)
            ->findOneBy(['slug' => 'unlimited-create-channel']);
        static::assertNotNull($channel);
        static::assertNull($channel->getMessageRetentionMonths());

        $this->entityManager->remove($channel);
        $this->entityManager->flush();
    }

    #[Test]
    public function testEditChannelAccessDeniedForNonCreator(): void
    {
        $container = $this->client->getContainer();
        $user2 = new User();
        $user2->setUsername('test_channel_user_2');
        $user2->setRoles(['ROLE_USER']);
        $passwordHasher = $container->get('security.user_password_hasher');
        $user2->setPassword($passwordHasher->hashPassword($user2, 'password123'));
        $this->entityManager->persist($user2);
        $this->entityManager->flush();

        $this->client->loginUser($user2);

        $this->client->request('POST', sprintf('/channels/%s/edit', $this->channel->getSlug()), [
            'name' => 'Nouveau Nom Test',
            'description' => 'Description Test',
            'messageRetentionMonths' => '12',
        ]);

        $this->assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function testCreateTodoListChannel(): void
    {
        $this->client->request('POST', '/channels/create', [
            'name' => 'Ma Todo List',
            'description' => 'Ma super liste de tâches',
            'messageRetentionMonths' => '6',
            'isTodoList' => '1',
        ]);

        $this->assertResponseRedirects('/channels/ma-todo-list');

        $this->entityManager->clear();
        $channel = $this->entityManager->getRepository(Channel::class)->findOneBy(['slug' => 'ma-todo-list']);
        static::assertNotNull($channel);
        static::assertTrue($channel->isTodoList());

        // Assert AuditLog was created
        $auditLog = $this->entityManager
            ->getRepository(AuditLog::class)
            ->findOneBy([
                'action' => AuditAction::CHANNEL_CREATE,
                'performedBy' => $this->testUser,
            ]);
        static::assertNotNull($auditLog);
        static::assertSame('ma-todo-list', $auditLog->getDetails()['slug']);

        if ($auditLog) {
            $this->entityManager->remove($auditLog);
        }
        if ($channel) {
            $this->entityManager->remove($channel);
        }
        $this->entityManager->flush();
    }

    #[Test]
    public function testTransformSubChannelToTodoList(): void
    {
        $subChannel = new Channel();
        $subChannel->setName('Sub Channel');
        $subChannel->setSlug('sub-channel-test');
        $subChannel->setCreator($this->testUser);
        $subChannel->addMember($this->testUser);

        $parentMessage = new \App\Entity\Message();
        $parentMessage->setContent('Parent Message content');
        $parentMessage->setAuthor($this->testUser);
        $parentMessage->setChannel($this->channel);
        $this->entityManager->persist($parentMessage);

        $subChannel->setParentMessage($parentMessage);
        $this->entityManager->persist($subChannel);
        $this->entityManager->flush();

        static::assertFalse($subChannel->isTodoList());

        $this->client->request('POST', '/channels/sub-channel-test/edit', [
            'name' => 'Sub Channel Edited',
            'description' => 'Sub channel description',
            'messageRetentionMonths' => '6',
            'isTodoList' => '1',
        ]);

        $this->assertResponseRedirects('/channels/sub-channel-edited');

        $this->entityManager->clear();
        $updatedSubChannel = $this->entityManager->getRepository(Channel::class)->find($subChannel->getId());
        static::assertNotNull($updatedSubChannel);
        static::assertTrue($updatedSubChannel->isTodoList());

        $this->entityManager->remove($updatedSubChannel);
        $dbParentMessage = $this->entityManager
            ->getRepository(\App\Entity\Message::class)
            ->find($parentMessage->getId());
        if ($dbParentMessage) {
            $this->entityManager->remove($dbParentMessage);
        }
        $this->entityManager->flush();
    }

    #[Test]
    public function testExportChannelSuccess(): void
    {
        // 1. Create a test message in the channel
        $msg = new \App\Entity\Message();
        $msg->setAuthor($this->testUser);
        $msg->setChannel($this->channel);
        $msg->setContent('Hello World');
        $this->entityManager->persist($msg);
        $this->entityManager->flush();

        // Mock FileUploadService to prevent S3 connection errors
        $this->client->disableReboot();
        $mock = $this->createMock(\App\Service\FileUploadService::class);
        $mock->method('exists')->willReturn(true);
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, 'zipped_data');
        rewind($stream);
        $mock->method('readStream')->willReturn($stream);
        $this->client->getContainer()->set(\App\Service\FileUploadService::class, $mock);

        // 2. Request export
        $this->client->request('POST', sprintf('/channels/%s/export', $this->channel->getSlug()));

        $this->assertResponseIsSuccessful();
        $content = $this->client->getResponse()->getContent();
        static::assertStringContainsString('Export demandé', $content);

        // 3. Verify database has the export
        $exportRepo = $this->entityManager->getRepository(\App\Entity\ChannelExport::class);
        $exports = $exportRepo->findAll();
        static::assertCount(1, $exports);
        $export = $exports[0];
        static::assertSame($this->channel->getName(), $export->getChannelName());
        static::assertSame($this->testUser->getId(), $export->getExportedBy()->getId());

        // 4. Request download of the export
        $this->client->request('GET', sprintf('/exports/%d/download', $export->getId()));
        $this->assertResponseIsSuccessful();
        $response = $this->client->getResponse();
        $dlContent = $this->client->getInternalResponse()->getContent();
        static::assertSame('zipped_data', $dlContent);

        $expectedContentType = class_exists(\ZipArchive::class) ? 'application/zip' : 'application/x-tar';
        static::assertSame($expectedContentType, $response->headers->get('Content-Type'));

        static::assertStringContainsString(
            $this->channel->getSlug() . '-export',
            $response->headers->get('Content-Disposition') ?? '',
        );
    }

    #[Test]
    public function testExportChannelGetMethodNotAllowed(): void
    {
        $this->client->request('GET', sprintf('/channels/%s/export', $this->channel->getSlug()));

        $this->assertResponseStatusCodeSame(405);
    }

    #[Test]
    public function testExportChannelAccessDenied(): void
    {
        // Create another user who is NOT a member/admin of the channel
        $container = $this->client->getContainer();
        $otherUser = new User();
        $otherUser->setUsername('test_channel_user_2');
        $otherUser->setRoles(['ROLE_USER']);
        $passwordHasher = $container->get('security.user_password_hasher');
        $otherUser->setPassword($passwordHasher->hashPassword($otherUser, 'password123'));
        $this->entityManager->persist($otherUser);
        $this->entityManager->flush();

        // Log in as the other user
        $this->client->loginUser($otherUser);

        // Try to export
        $this->client->request('POST', sprintf('/channels/%s/export', $this->channel->getSlug()));

        $this->assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function testDeleteChannelSuccess(): void
    {
        // 1. Create a channel to delete
        $channelToDelete = new Channel();
        $channelToDelete->setName('Channel to Delete');
        $channelToDelete->setSlug('channel-to-delete');
        $channelToDelete->setCreator($this->testUser);
        $channelToDelete->addMember($this->testUser);
        $this->entityManager->persist($channelToDelete);
        $this->entityManager->flush();

        // 2. Request delete
        $this->client->request('POST', '/channels/channel-to-delete/delete');
        $this->assertResponseRedirects('/');

        $this->entityManager->clear();
        $dbChannel = $this->entityManager->getRepository(Channel::class)->findOneBy(['slug' => 'channel-to-delete']);
        static::assertNull($dbChannel);

        // 3. Assert AuditLog was created
        $auditLog = $this->entityManager
            ->getRepository(AuditLog::class)
            ->findOneBy([
                'action' => 'channel_delete',
                'performedBy' => $this->testUser,
            ]);
        static::assertNotNull($auditLog);
        static::assertSame('channel-to-delete', $auditLog->getDetails()['slug']);

        if ($auditLog) {
            $this->entityManager->remove($auditLog);
            $this->entityManager->flush();
        }
    }

    #[Test]
    public function testFlaggedModerationMessageIsMaskedInFeed(): void
    {
        $message = new \App\Entity\Message();
        $message->setAuthor($this->testUser);
        $message->setChannel($this->channel);
        $message->setContent('Ceci est un texte toxique secret');
        $message->setModerationStatus('flagged');
        $message->setModerationReason('Contenu toxique détecté');
        $this->entityManager->persist($message);
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', sprintf('/channels/%s', $this->channel->getSlug()));
        $this->assertResponseIsSuccessful();

        $content = $this->client->getResponse()->getContent();
        static::assertStringContainsString('is-flagged-moderation', $content);
        static::assertStringContainsString('moderation-flagged', $content);
        static::assertStringContainsString('Ce message est temporairement masqué en attente de modération.', $content);
        static::assertStringNotContainsString('Ceci est un texte toxique secret', $content);
    }

    #[Test]
    public function testUnreadChannelWithMultipleMembersNotDuplicatedInSidebar(): void
    {
        $publicWorkspace = $this->entityManager
            ->getRepository(\App\Entity\Workspace::class)
            ->findOneBy(['isPublic' => true]);
        if ($publicWorkspace) {
            $this->channel->setWorkspace($publicWorkspace);
            $publicWorkspace->addMember($this->testUser);
        }

        $otherUser = new User();
        $otherUser->setUsername('test_channel_user_2');
        $otherUser->setRoles(['ROLE_USER']);
        $passwordHasher = $this->client->getContainer()->get('security.user_password_hasher');
        $otherUser->setPassword($passwordHasher->hashPassword($otherUser, 'password123'));
        $this->entityManager->persist($otherUser);

        if ($publicWorkspace) {
            $publicWorkspace->addMember($otherUser);
        }

        // Add second member to channel
        $this->channel->addMember($otherUser);

        // Create an unread message authored by otherUser
        $msg = new \App\Entity\Message();
        $msg->setAuthor($otherUser);
        $msg->setChannel($this->channel);
        $msg->setContent('Message non lu');
        $this->entityManager->persist($msg);
        $this->entityManager->flush();

        // Check findAllForUser returns channel only once
        $channelRepo = $this->entityManager->getRepository(Channel::class);
        $userChannels = $channelRepo->findAllForUser($this->testUser);
        $matching = array_filter($userChannels, fn(Channel $c) => $c->getId() === $this->channel->getId());
        static::assertCount(1, $matching);

        // Request dashboard / channel page
        $crawler = $this->client->request('GET', sprintf('/channels/%s', $this->channel->getSlug()));
        $this->assertResponseIsSuccessful();

        // The channel should only be rendered once in the sidebar
        $channelLinks = $crawler->filter(sprintf('.channel-link[data-channel-slug="%s"]', $this->channel->getSlug()));
        static::assertCount(1, $channelLinks);
    }

    #[Test]
    public function testOpenDmCreatesAndRedirectsToDmChannel(): void
    {
        $otherUser = new User();
        $otherUser->setUsername('dm_target_user');
        $otherUser->setRoles(['ROLE_USER']);
        $passwordHasher = $this->client->getContainer()->get('security.user_password_hasher');
        $otherUser->setPassword($passwordHasher->hashPassword($otherUser, 'password123'));
        $this->entityManager->persist($otherUser);
        $this->entityManager->flush();

        $this->client->request('GET', '/dm/dm_target_user');

        $minId = min($this->testUser->getId(), $otherUser->getId());
        $maxId = max($this->testUser->getId(), $otherUser->getId());
        $expectedSlug = sprintf('dm-%d-%d', $minId, $maxId);

        $this->assertResponseRedirects('/channels/' . $expectedSlug);

        // Accessing the created DM channel
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testOpenDmWithSelfFails(): void
    {
        $this->client->request('GET', sprintf('/dm/%s', $this->testUser->getUsername()));
        $this->assertResponseRedirects('/');
    }

    #[Test]
    public function testLeavePublicChannelRemovesItFromSidebarAndShowsJoinPrompt(): void
    {
        $publicWorkspace = $this->entityManager
            ->getRepository(\App\Entity\Workspace::class)
            ->findOneBy(['isPublic' => true]);
        if (!$publicWorkspace) {
            $publicWorkspace = new \App\Entity\Workspace();
            $publicWorkspace->setName('Public');
            $publicWorkspace->setSlug('public');
            $publicWorkspace->setIsPublic(true);
            $this->entityManager->persist($publicWorkspace);
        }
        $publicWorkspace->addMember($this->testUser);

        $publicChannel = new Channel();
        $publicChannel->setName('Public Leave Test');
        $publicChannel->setSlug('test-public-leave');
        $publicChannel->setCreator($this->testUser);
        $publicChannel->setWorkspace($publicWorkspace);
        $publicChannel->addMember($this->testUser);
        $this->entityManager->persist($publicChannel);
        $this->entityManager->flush();

        // Confirm it is in findAllForUser before leaving
        $channelRepo = $this->entityManager->getRepository(Channel::class);
        $slugsBefore = array_map(static fn(Channel $c) => $c->getSlug(), $channelRepo->findAllForUser($this->testUser));
        static::assertContains('test-public-leave', $slugsBefore);

        // Leave the public channel
        $this->client->request('POST', '/channels/test-public-leave/leave');
        $this->assertResponseRedirects('/');

        // Refresh EM and verify channel is no longer in findAllForUser
        $this->entityManager = $this->client->getContainer()->get('doctrine')->getManager();
        $this->entityManager->clear();
        $reloadedUser = $this->entityManager->getRepository(User::class)->find($this->testUser->getId());
        $channelRepo = $this->entityManager->getRepository(Channel::class);
        $slugsAfter = array_map(static fn(Channel $c) => $c->getSlug(), $channelRepo->findAllForUser($reloadedUser));
        static::assertNotContains('test-public-leave', $slugsAfter);

        // Visiting the left public channel shows the join prompt instead of chat feed
        $crawler = $this->client->request('GET', '/channels/test-public-leave');
        $this->assertResponseIsSuccessful();
        static::assertCount(0, $crawler->filter('.channel-link[data-channel-slug="test-public-leave"]'));
        static::assertStringContainsString('Rejoindre le canal', (string) $this->client->getResponse()->getContent());
    }

    #[Test]
    public function testChannelPageSqlQueryBudgetAndNoDuplicateQueries(): void
    {
        // Warmup request so one-time UserBootstrapService + UserChannelRead creation run first
        $this->client->request('GET', sprintf('/channels/%s', $this->channel->getSlug()));
        $this->assertResponseIsSuccessful();

        // Measured steady-state request with Symfony profiler enabled
        $this->client->enableProfiler();
        $this->client->request('GET', sprintf('/channels/%s', $this->channel->getSlug()));
        $this->assertResponseIsSuccessful();

        $profile = $this->client->getProfile();
        static::assertNotNull($profile);

        /** @var \Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector $dbCollector */
        $dbCollector = $profile->getCollector('db');
        $queryCount = $dbCollector->getQueryCount();

        static::assertLessThanOrEqual(
            20,
            $queryCount,
            sprintf('Expected <= 20 SQL queries on steady-state channel load, got %d.', $queryCount),
        );

        $queriesBySql = [];
        /** @var array<string, list<array{sql?: string}>> $allQueries */
        $allQueries = $dbCollector->getQueries();
        foreach ($allQueries as $connectionQueries) {
            foreach ($connectionQueries as $query) {
                $sql = (string) ($query['sql'] ?? '');
                $queriesBySql[$sql] = ($queriesBySql[$sql] ?? 0) + 1;
            }
        }

        $duplicates = array_filter($queriesBySql, static fn(int $count): bool => $count > 1);
        static::assertSame(
            [],
            $duplicates,
            sprintf('Duplicate SQL queries detected on GET /channels/{slug}: %s', json_encode($duplicates)),
        );
    }
}
