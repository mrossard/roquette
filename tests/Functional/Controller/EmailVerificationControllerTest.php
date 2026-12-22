<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[AllowMockObjectsWithoutExpectations]
class EmailVerificationControllerTest extends WebTestCase
{
    private EntityManagerInterface $entityManager;
    private $client;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $container = $this->client->getContainer();
        $this->entityManager = $container->get('doctrine')->getManager();

        $this->cleanup();

        $user = new User();
        $user->setUsername('test_email_user');
        $user->setEmail('test_email@example.com');
        $user->setRoles(['ROLE_USER']);
        $passwordHasher = $container->get('security.user_password_hasher');
        $user->setPassword($passwordHasher->hashPassword($user, 'password123'));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->user = $user;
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
        $user = $userRepository->findOneBy(['username' => 'test_email_user']);
        if ($user) {
            $this->entityManager->remove($user);
            $this->entityManager->flush();
        }
    }

    #[Test]
    public function testResendVerificationGetMethodNotAllowed(): void
    {
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/verify-email/resend');
        $this->assertResponseStatusCodeSame(405);
    }

    #[Test]
    public function testResendVerificationPostSuccess(): void
    {
        $this->client->loginUser($this->user);
        $this->client->request('POST', '/verify-email/resend');

        $this->assertResponseRedirects('/account');
    }

    #[Test]
    public function testResendVerificationFromAccountPage(): void
    {
        $this->client->loginUser($this->user);
        $crawler = $this->client->request('GET', '/account');
        $this->assertResponseIsSuccessful();

        $form = $crawler->selectButton('Renvoyer l\'email')->form();
        $this->client->submit($form);

        $this->assertResponseRedirects('/account');
    }

    #[Test]
    public function testVerifyEmailWithValidTokenUnauthenticated(): void
    {
        $token = bin2hex(random_bytes(32));
        $this->user->setEmailVerificationToken($token);
        $this->entityManager->flush();

        // Unauthenticated request
        $this->client->request('GET', '/verify-email/' . $token);

        // Should process token and redirect to app_dashboard (path: '/')
        $this->assertResponseRedirects('/');

        $this->entityManager->refresh($this->user);
        static::assertTrue($this->user->isEmailVerified());
        static::assertNull($this->user->getEmailVerificationToken());
    }

    #[Test]
    public function testVerifyEmailWithInvalidTokenUnauthenticated(): void
    {
        $dummyToken = str_repeat('a', 64);
        $this->client->request('GET', '/verify-email/' . $dummyToken);

        // When token is processed by controller but invalid, it redirects to /login with flash
        $this->assertResponseRedirects('/login');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.error-alert', 'Lien de vérification invalide');
    }
}

