<?php

declare(strict_types=1);

namespace App\Service\Kev;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

readonly class KevClient
{
    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire(env: 'KEV_ENDPOINT')]
        private string $endpoint = 'http://ollaya:11435',
        #[Autowire(env: 'KEV_MODEL')]
        private string $model = 'kev:0.8b',
        #[Autowire(env: 'float:KEV_TIMEOUT')]
        private float $timeout = 30.0,
        #[Autowire(env: 'bool:KEV_ENABLED')]
        private bool $enabled = false,
        private ?LoggerInterface $logger = null,
    ) {}

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    /**
     * @param string|array<string, mixed> $state
     * @param array<string, array<string, mixed>> $questions
     */
    public function decide(string|array $state, array $questions, ?string $model = null): ?KevResponse
    {
        if ($questions === []) {
            $this->logger?->warning('KevClient: decide called with empty questions list.');

            return null;
        }

        $serializedState = $state;
        if (\is_array($state)) {
            $encodedState = json_encode($state, JSON_UNESCAPED_UNICODE);
            $serializedState = \is_string($encodedState) && $encodedState !== '' ? $encodedState : '{}';
        }

        $targetModel = $model ?? $this->model;
        $url = rtrim($this->endpoint, '/') . '/v1/systemone';

        $payload = [
            'model' => $targetModel,
            'state' => $serializedState,
            'questions' => $questions,
        ];

        $startedAt = microtime(true);

        try {
            $response = $this->httpClient->request('POST', $url, [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ],
                'json' => $payload,
                'timeout' => $this->timeout,
            ]);

            $statusCode = $response->getStatusCode();
            if ($statusCode !== 200) {
                $this->logger?->error('KevClient: HTTP request failed', [
                    'status_code' => $statusCode,
                    'endpoint' => $url,
                    'body' => $response->getContent(false),
                ]);

                return null;
            }

            $rawContent = $response->getContent();
            $data = json_decode($rawContent, true);

            if (!\is_array($data)) {
                $this->logger?->error('KevClient: response is not valid JSON', [
                    'raw' => $rawContent,
                ]);

                return null;
            }

            $durationMs = (int) ((microtime(true) - $startedAt) * 1000);
            $this->logger?->info('KevClient: decision received', [
                'model' => $targetModel,
                'durationMs' => $durationMs,
                'answers' => $data['answers'] ?? [],
                'usage' => $data['usage'] ?? null,
            ]);

            return KevResponse::fromArray($data);
        } catch (\Throwable $e) {
            $this->logger?->error('KevClient: request failed with exception', [
                'endpoint' => $url,
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);

            return null;
        }
    }
}
