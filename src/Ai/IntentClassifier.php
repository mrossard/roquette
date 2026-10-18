<?php

declare(strict_types=1);

namespace App\Ai;

use App\Entity\Channel;
use App\Entity\Workspace;
use App\Service\RobotUserProvider;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Classifies a user request into an assistant intent (help / resumer / sondage)
 * and extracts the target channel slug when relevant.
 *
 * Uses a keyword fast-path first to avoid an LLM round-trip on unambiguous
 * requests, then uses KevIntentClassifier if enabled, and falls back to
 * LlmIntentClassifier.
 */
final readonly class IntentClassifier
{
    public function __construct(
        private LlmIntentClassifier $llmClassifier,
        private RobotUserProvider $robotUserProvider,
        private ?KevIntentClassifier $kevClassifier = null,
        #[Autowire(env: 'bool:KEV_ENABLED')]
        private bool $kevEnabled = false,
        private ?LoggerInterface $logger = null,
    ) {}

    /**
     * @param list<Channel> $channels
     * @return array{intent: AssistantIntent, channelSlug: string|null, targetTool: string|null}
     */
    public function classify(
        string $question,
        array $channels,
        string $currentChannelSlug,
        ?Workspace $currentWorkspace = null,
    ): array {
        $keywordMatch = $this->classifyByKeywords($question);
        if ($keywordMatch !== null) {
            $intent = $keywordMatch['intent'];
            $targetTool = $keywordMatch['targetTool'];
            $channelSlug = $intent === AssistantIntent::Summarize
                ? $this->extractChannelSlug($question, $channels, $currentChannelSlug)
                : null;

            $this->logger?->info('IntentClassifier: request decided via keyword fast-path', [
                'question' => $question,
                'intent' => $intent->value,
                'channelSlug' => $channelSlug,
                'targetTool' => $targetTool,
            ]);

            return [
                'intent' => $intent,
                'channelSlug' => $channelSlug,
                'targetTool' => $targetTool,
            ];
        }

        if ($this->kevEnabled && $this->kevClassifier !== null) {
            $kevResult = $this->kevClassifier->classify($question, $channels, $currentChannelSlug, $currentWorkspace);
            if ($kevResult !== null) {
                if ($kevResult['intent'] === AssistantIntent::Summarize && $kevResult['channelSlug'] === null) {
                    $kevResult['channelSlug'] = $this->extractChannelSlug($question, $channels, $currentChannelSlug);
                }

                $this->logger?->info('IntentClassifier: request decided via Kev', [
                    'question' => $question,
                    'intent' => $kevResult['intent']->value,
                    'channelSlug' => $kevResult['channelSlug'],
                    'targetTool' => $kevResult['targetTool'] ?? null,
                ]);

                return $kevResult;
            }

            $this->logger?->info(
                'IntentClassifier: Kev classification returned null or below threshold, falling back to LLM.',
            );
        }

        $llmResult = $this->llmClassifier->classify($question, $channels, $currentChannelSlug, $currentWorkspace);

        return [
            'intent' => $llmResult['intent'] ?? AssistantIntent::Help,
            'channelSlug' => $llmResult['channelSlug'] ?? null,
            'targetTool' => null,
        ];
    }

    /**
     * @return array{intent: AssistantIntent, targetTool: string|null}|null
     */
    private function classifyByKeywords(string $question): ?array
    {
        $normalized = mb_strtolower($question);

        if (
            preg_match(
                '/\b(?:r[ée]sum[ée]|r[ée]sumer|r[ée]cap|synth[èe]se|synth[èe]tiser)\b|r[ée]sume-moi|fais.{0,30}(?:r[ée]sum[ée]|synth[èe]se)/iu',
                $normalized,
            ) === 1
        ) {
            return ['intent' => AssistantIntent::Summarize, 'targetTool' => 'summarize_channel'];
        }

        if (
            preg_match(
                '/\b(?:sondage|scrutin|sonder|voter)\b|lance.{0,30}(?:sondage|vote)|cr[ée]e.{0,30}(?:sondage|vote)/iu',
                $normalized,
            ) === 1
        ) {
            return ['intent' => AssistantIntent::Poll, 'targetTool' => 'create_poll'];
        }

        if (
            preg_match(
                '/\b(?:rappelle[- ]moi|alerte[- ]moi|minuteur\s+de)\b|\brappel\s*:|\b(?:programme|programmer|mets|mettre|cr[ée]e|cr[ée]er|planifie|planifier).{0,15}rappel\b/iu',
                $normalized,
            ) === 1
        ) {
            return ['intent' => AssistantIntent::Help, 'targetTool' => 'schedule_reminder'];
        }

        if (
            preg_match(
                '/\b(?:cherche|recherche|retrouve|trouve).{0,25}(?:messages?|discussions?|fichiers?|liens?|posts?)\b|\b(?:cherche|recherche|retrouve).{0,20}(?:dans\s+l\'historique|dans\s+les\s+salons|dans\s+les\s+canaux)\b|\bo[uù]\s+(?:a-t-on|est-ce\s+qu\'on\s+a)\s+parl[ée]\s+de\b/iu',
                $normalized,
            ) === 1
        ) {
            return ['intent' => AssistantIntent::Help, 'targetTool' => 'search_messages'];
        }

        return null;
    }

    /**
     * @param list<Channel> $channels
     */
    private function extractChannelSlug(string $question, array $channels, string $currentChannelSlug): ?string
    {
        if (
            !$this->robotUserProvider->isRobotDmChannel($currentChannelSlug)
            && preg_match('/\b(?:ce\s+canal|mon\s+canal|ici)\b/iu', $question) === 1
        ) {
            return $currentChannelSlug;
        }

        $normalizedQuestion = $this->normalizeText($question);

        foreach ($channels as $channel) {
            $slug = $this->normalizeText((string) $channel->getSlug());
            $name = $this->normalizeText((string) $channel->getName());

            if ($this->matchesChannelReference($normalizedQuestion, $slug)) {
                return (string) $channel->getSlug();
            }

            if ($this->matchesChannelReference($normalizedQuestion, $name)) {
                return (string) $channel->getSlug();
            }
        }

        return null;
    }

    private function matchesChannelReference(string $normalizedQuestion, string $candidate): bool
    {
        if ($candidate === '') {
            return false;
        }

        return preg_match('/#?' . preg_quote($candidate, '/') . '(?![\p{L}\p{N}-])/iu', $normalizedQuestion) === 1;
    }

    private function normalizeText(string $text): string
    {
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII', $text);

        return mb_strtolower($ascii !== false ? $ascii : $text);
    }
}
