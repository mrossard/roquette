<?php

declare(strict_types=1);

namespace App\Tests\Unit\Ai;

use App\Ai\AssistantIntent;
use App\Ai\KevIntentClassifier;
use App\Entity\Channel;
use App\Service\Kev\KevClient;
use App\Service\Kev\KevResponse;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
final class KevIntentClassifierTest extends TestCase
{
    private function makeChannel(string $name, string $slug): Channel
    {
        $channel = new Channel();
        $channel->setName($name);
        $channel->setSlug($slug);

        return $channel;
    }

    public function testClassifySummarizeWithTargetChannel(): void
    {
        $client = $this->createMock(KevClient::class);
        $client->method('decide')->willReturn(new KevResponse('jaredpalmer/kev-0.8b', [
            'intent' => [
                'choice' => 'resumer',
                'confidence' => 0.91,
            ],
            'target_channel' => [
                'choice' => 'dev',
                'confidence' => 0.88,
            ],
        ]));

        $channels = [
            $this->makeChannel('Général', 'general'),
            $this->makeChannel('Développement', 'dev'),
        ];

        $classifier = new KevIntentClassifier($client, confidenceThreshold: 0.65);
        $result = $classifier->classify('Que s\'est-il passé sur dev récemment ?', $channels, 'general');

        static::assertNotNull($result);
        static::assertSame(AssistantIntent::Summarize, $result['intent']);
        static::assertSame('dev', $result['channelSlug']);
    }

    public function testClassifyPoll(): void
    {
        $client = $this->createMock(KevClient::class);
        $client->method('decide')->willReturn(new KevResponse('jaredpalmer/kev-0.8b', [
            'intent' => [
                'choice' => 'sondage',
                'confidence' => 0.85,
            ],
        ]));

        $classifier = new KevIntentClassifier($client, confidenceThreshold: 0.65);
        $result = $classifier->classify('Qui est chaud pour un resto ce midi ?', [], 'general');

        static::assertNotNull($result);
        static::assertSame(AssistantIntent::Poll, $result['intent']);
        static::assertNull($result['channelSlug']);
    }

    public function testClassifyHelp(): void
    {
        $client = $this->createMock(KevClient::class);
        $client->method('decide')->willReturn(new KevResponse('jaredpalmer/kev-0.8b', [
            'intent' => [
                'choice' => 'help',
                'confidence' => 0.95,
            ],
        ]));

        $classifier = new KevIntentClassifier($client, confidenceThreshold: 0.65);
        $result = $classifier->classify('Comment réinitialiser mon mot de passe ?', [], 'general');

        static::assertNotNull($result);
        static::assertSame(AssistantIntent::Help, $result['intent']);
        static::assertNull($result['channelSlug']);
    }

    public function testLowConfidenceReturnsNullForFallback(): void
    {
        $client = $this->createMock(KevClient::class);
        $client->method('decide')->willReturn(new KevResponse('kev:0.8b', [
            'intent' => [
                'choice' => 'resumer',
                'confidence' => 0.35,
            ],
        ]));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');

        $classifier = new KevIntentClassifier($client, confidenceThreshold: 0.50, logger: $logger);
        $result = $classifier->classify('phrase très ambiguë', [], 'general');

        static::assertNull($result);
    }

    public function testClearProbabilityMarginAcceptsClassificationEvenIfConfidenceBelowThreshold(): void
    {
        $client = $this->createMock(KevClient::class);
        $client->method('decide')->willReturn(new KevResponse('kev:0.8b', [
            'action' => [
                'choice' => 'schedule_reminder',
                'confidence' => 0.35,
                'probabilities' => [
                    'schedule_reminder' => 0.46,
                    'chat' => 0.18,
                    'create_poll' => 0.14,
                    'summarize_channel' => 0.11,
                    'search_messages' => 0.11,
                ],
            ],
        ]));

        // Confidence threshold is 0.40, confidence is 0.35, but margin is 0.28 (>= 0.15)
        $classifier = new KevIntentClassifier($client, confidenceThreshold: 0.40);
        $result = $classifier->classify('dans 2 heures', [], 'general');

        static::assertNotNull($result);
        static::assertSame(AssistantIntent::Help, $result['intent']);
        static::assertSame('schedule_reminder', $result['targetTool']);
    }

    public function testNarrowMarginRejectsAndFallsBack(): void
    {
        $client = $this->createMock(KevClient::class);
        $client->method('decide')->willReturn(new KevResponse('kev:0.8b', [
            'action' => [
                'choice' => 'chat',
                'confidence' => 0.25,
                'probabilities' => [
                    'chat' => 0.26,
                    'schedule_reminder' => 0.24,
                    'create_poll' => 0.20,
                    'summarize_channel' => 0.15,
                    'search_messages' => 0.15,
                ],
            ],
        ]));

        $classifier = new KevIntentClassifier($client, confidenceThreshold: 0.40);
        $result = $classifier->classify('très indécis', [], 'general');

        static::assertNull($result);
    }

    public function testUnknownIntentReturnsNull(): void
    {
        $client = $this->createMock(KevClient::class);
        $client->method('decide')->willReturn(new KevResponse('jaredpalmer/kev-0.8b', [
            'intent' => [
                'choice' => 'unknown_intent',
                'confidence' => 0.99,
            ],
        ]));

        $classifier = new KevIntentClassifier($client, confidenceThreshold: 0.65);
        $result = $classifier->classify('test', [], 'general');

        static::assertNull($result);
    }

    public function testClientErrorReturnsNull(): void
    {
        $client = $this->createMock(KevClient::class);
        $client->method('decide')->willReturn(null);

        $classifier = new KevIntentClassifier($client, confidenceThreshold: 0.65);
        $result = $classifier->classify('test', [], 'general');

        static::assertNull($result);
    }

    public function testClassifyActionScheduleReminder(): void
    {
        $client = $this->createMock(KevClient::class);
        $client->method('decide')->willReturn(new KevResponse('kev:0.8b', [
            'action' => [
                'choice' => 'schedule_reminder',
                'confidence' => 0.88,
            ],
        ]));

        $classifier = new KevIntentClassifier($client, confidenceThreshold: 0.50);
        $result = $classifier->classify('rappelle moi dans 10 minutes', [], 'general');

        static::assertNotNull($result);
        static::assertSame(AssistantIntent::Help, $result['intent']);
        static::assertSame('schedule_reminder', $result['targetTool']);
        static::assertNull($result['channelSlug']);
    }

    public function testClassifyActionSearchMessages(): void
    {
        $client = $this->createMock(KevClient::class);
        $client->method('decide')->willReturn(new KevResponse('kev:0.8b', [
            'action' => [
                'choice' => 'search_messages',
                'confidence' => 0.75,
            ],
        ]));

        $classifier = new KevIntentClassifier($client, confidenceThreshold: 0.50);
        $result = $classifier->classify('retrouve les messages de Paul', [], 'general');

        static::assertNotNull($result);
        static::assertSame(AssistantIntent::Help, $result['intent']);
        static::assertSame('search_messages', $result['targetTool']);
    }

    public function testClassifyActionSummarizeChannel(): void
    {
        $client = $this->createMock(KevClient::class);
        $client->method('decide')->willReturn(new KevResponse('kev:0.8b', [
            'action' => [
                'choice' => 'summarize_channel',
                'confidence' => 0.90,
            ],
        ]));

        $classifier = new KevIntentClassifier($client, confidenceThreshold: 0.50);
        $result = $classifier->classify('fais le bilan de dev', [], 'general');

        static::assertNotNull($result);
        static::assertSame(AssistantIntent::Summarize, $result['intent']);
        static::assertSame('summarize_channel', $result['targetTool']);
    }

    public function testBuildQuestionsPassesRefinedActionCriteria(): void
    {
        $capturedQuestions = null;
        $client = $this->createMock(KevClient::class);
        $client
            ->expects($this->once())
            ->method('decide')
            ->willReturnCallback(static function (array $state, array $questions) use (
                &$capturedQuestions,
            ): KevResponse {
                $capturedQuestions = $questions;

                return new KevResponse('kev:0.8b', [
                    'action' => ['choice' => 'schedule_reminder', 'confidence' => 0.95],
                ]);
            });

        $classifier = new KevIntentClassifier($client);
        $classifier->classify('dans 2 heures', [], 'general');

        static::assertIsArray($capturedQuestions);
        static::assertArrayHasKey('action', $capturedQuestions);
        $criteria = $capturedQuestions['action']['criteria'] ?? [];
        static::assertArrayHasKey('schedule_reminder', $criteria);
        static::assertArrayHasKey('create_poll', $criteria);
        static::assertArrayHasKey('search_messages', $criteria);
        static::assertArrayHasKey('summarize_channel', $criteria);
        static::assertArrayHasKey('chat', $criteria);
        static::assertStringContainsString('dans 2 heures', $criteria['schedule_reminder']);
        static::assertStringContainsString('vote', $criteria['create_poll']);
        static::assertStringContainsString('fichiers', $criteria['search_messages']);
        static::assertStringContainsString('synthèse', $criteria['summarize_channel']);
    }
}
