<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Kev;

use App\Service\Kev\KevClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class KevClientTest extends TestCase
{
    public function testDecideReturnsParsedKevResponseOnSuccess(): void
    {
        $mockJson = json_encode([
            'model' => 'jaredpalmer/kev-0.8b',
            'answers' => [
                'intent' => [
                    'type' => 'choice',
                    'choice' => 'resumer',
                    'probabilities' => [
                        'resumer' => 0.92,
                        'sondage' => 0.05,
                        'help' => 0.03,
                    ],
                    'confidence' => 0.92,
                ],
                'target_channel' => [
                    'type' => 'choice',
                    'choice' => 'general',
                    'probabilities' => [
                        'general' => 0.95,
                        'none' => 0.05,
                    ],
                    'confidence' => 0.95,
                ],
            ],
            'usage' => [
                'input_tokens' => 30,
                'output_tokens' => 0,
            ],
        ]);

        $mockResponse = new MockResponse((string) $mockJson, [
            'http_code' => 200,
            'response_headers' => ['content-type' => 'application/json'],
        ]);

        $httpClient = new MockHttpClient($mockResponse);
        $client = new KevClient(
            httpClient: $httpClient,
            endpoint: 'http://ollaya:11435',
            model: 'jaredpalmer/kev-0.8b',
            timeout: 2.0,
            enabled: true,
        );

        $response = $client->decide('test state', [
            'intent' => ['type' => 'choice', 'criteria' => ['resumer', 'sondage', 'help']],
        ]);

        static::assertNotNull($response);
        static::assertSame('jaredpalmer/kev-0.8b', $response->model);
        static::assertSame('resumer', $response->getChoice('intent'));
        static::assertSame(0.92, $response->getConfidence('intent'));
        static::assertSame(
            ['resumer' => 0.92, 'sondage' => 0.05, 'help' => 0.03],
            $response->getProbabilities('intent'),
        );
        static::assertSame('general', $response->getChoice('target_channel'));
    }

    public function testDecideReturnsNullOnEmptyQuestions(): void
    {
        $httpClient = new MockHttpClient();
        $client = new KevClient($httpClient);

        $response = $client->decide('some state', []);

        static::assertNull($response);
        static::assertSame(0, $httpClient->getRequestsCount());
    }

    public function testDecideReturnsNullOnHttpError(): void
    {
        $mockResponse = new MockResponse('Internal Server Error', ['http_code' => 500]);
        $httpClient = new MockHttpClient($mockResponse);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        $client = new KevClient(httpClient: $httpClient, logger: $logger);

        $response = $client->decide('state', [
            'intent' => ['type' => 'choice', 'criteria' => ['help']],
        ]);

        static::assertNull($response);
    }

    public function testDecideReturnsNullOnNonJsonResponse(): void
    {
        $mockResponse = new MockResponse('not a valid json', ['http_code' => 200]);
        $httpClient = new MockHttpClient($mockResponse);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        $client = new KevClient(httpClient: $httpClient, logger: $logger);

        $response = $client->decide('state', [
            'intent' => ['type' => 'choice', 'criteria' => ['help']],
        ]);

        static::assertNull($response);
    }
}
