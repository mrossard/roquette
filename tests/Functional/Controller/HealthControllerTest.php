<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class HealthControllerTest extends WebTestCase
{
    #[Test]
    public function testHealthCheckIsPubliclyAccessible(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/health');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'application/json');

        $data = json_decode($client->getResponse()->getContent(), true);
        static::assertIsArray($data);
        static::assertSame('UP', $data['status']);
        static::assertSame('UP', $data['services']['database']);
        static::assertSame('UP', $data['services']['cache']);
    }
}
