<?php

declare(strict_types=1);

namespace App\Ai;

use App\Entity\Channel;
use App\Entity\Workspace;
use App\Service\Kev\KevClient;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Classifies a user request into an assistant intent (help / resumer / sondage)
 * using the Kev decision model via POST /v1/systemone.
 */
readonly class KevIntentClassifier
{
    public function __construct(
        private KevClient $kevClient,
        #[Autowire(env: 'float:KEV_CONFIDENCE_THRESHOLD')]
        private float $confidenceThreshold = 0.40,
        private ?LoggerInterface $logger = null,
    ) {}

    /**
     * @param list<Channel> $channels
     * @return array{intent: AssistantIntent, channelSlug: string|null, targetTool: string|null}|null
     */
    public function classify(
        string $question,
        array $channels,
        string $currentChannelSlug,
        ?Workspace $currentWorkspace = null,
    ): ?array {
        $state = [
            'message' => $question,
            'currentWorkspace' => $currentWorkspace?->getName(),
            'currentChannel' => $currentChannelSlug,
        ];

        $response = $this->kevClient->decide($state, $this->buildQuestions());
        if ($response === null) {
            return null;
        }

        $actionKey = $response->getChoice('action') !== null ? 'action' : 'intent';
        $choice = $response->getChoice($actionKey);
        if ($choice === null) {
            $this->logger?->warning('KevIntentClassifier: no action/intent choice returned in response', [
                'question' => $question,
                'answers' => $response->answers,
            ]);

            return null;
        }

        $confidence = $response->getConfidence($actionKey);
        $probabilities = $response->getProbabilities($actionKey);

        if (!$this->isConfident($confidence, $choice, $probabilities)) {
            $this->logger?->info('KevIntentClassifier: confidence and margin below threshold, falling back to LLM', [
                'question' => $question,
                'confidence' => $confidence,
                'threshold' => $this->confidenceThreshold,
                'action' => $choice,
                'probabilities' => $probabilities,
            ]);

            return null;
        }

        [$intent, $targetTool] = match ($choice) {
            'schedule_reminder' => [AssistantIntent::Help, 'schedule_reminder'],
            'create_poll', 'sondage' => [AssistantIntent::Poll, 'create_poll'],
            'search_messages' => [AssistantIntent::Help, 'search_messages'],
            'summarize_channel', 'resumer' => [AssistantIntent::Summarize, 'summarize_channel'],
            'chat', 'help' => [AssistantIntent::Help, null],
            default => [null, null],
        };

        if ($intent === null) {
            $this->logger?->warning('KevIntentClassifier: unknown action choice', [
                'question' => $question,
                'choice' => $choice,
            ]);

            return null;
        }

        $channelSlugs = array_values(array_filter(
            array_map(static fn(Channel $c) => $c->getSlug(), $channels),
            static fn(?string $slug): bool => $slug !== null && $slug !== '',
        ));
        $channelSlug = $this->resolveTargetChannel($intent, $response->getChoice('target_channel'), $channelSlugs);

        $this->logger?->info('KevIntentClassifier: classified successfully', [
            'question' => $question,
            'intent' => $intent->value,
            'targetTool' => $targetTool,
            'channelSlug' => $channelSlug,
            'confidence' => $confidence,
            'probabilities' => $probabilities,
        ]);

        return [
            'intent' => $intent,
            'channelSlug' => $channelSlug,
            'targetTool' => $targetTool,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function buildQuestions(): array
    {
        return [
            'action' => [
                'type' => 'choice',
                'instructions' => 'Determine which tool or action is requested by the user in the Roquette messaging app (identifier l\'outil ou l\'action attendue).',
                'criteria' => [
                    'schedule_reminder' => 'Schedule a reminder, alert, or timer. Demande ou précision de rappel futur : "rappelle-moi de...", "mets un rappel", "programme une alerte", "minuteur", ou un délai/horaire de rappel ("dans 2 heures", "dans 10 minutes", "à 18h", "ce soir").',
                    'create_poll' => 'Create an interactive poll or survey with choices. Création de sondage ou vote : "crée un sondage", "lance un vote", "faisons un sondage", "qui est partant entre A et B", choix multiples.',
                    'search_messages' => 'Search past messages, files, or discussions. Recherche dans l\'historique des salons : "cherche le message", "retrouve la discussion sur...", "trouve les fichiers de Paul", "où a-t-on parlé de...".',
                    'summarize_channel' => 'Summarize or recap messages from a channel. Résumé ou synthèse d\'un salon : "résume le canal", "fais un récap", "synthèse des échanges", "qu\'est-ce qui s\'est dit récemment", "bilan", "topo".',
                    'chat' => 'General questions, documentation, help, or conversation without tool. Questions sur l\'application Roquette ("comment faire pour...", "aide"), salutations ("bonjour", "merci") ou discussion générale.',
                ],
            ],
        ];
    }

    /**
     * @param array<string, float> $probabilities
     */
    private function isConfident(?float $confidence, ?string $choice, array $probabilities): bool
    {
        if ($confidence !== null && $confidence >= $this->confidenceThreshold) {
            return true;
        }

        if ($choice === null || $probabilities === []) {
            return false;
        }

        $choiceProb = $probabilities[$choice] ?? 0.0;
        if ($choiceProb < 0.30) {
            return false;
        }

        $otherProbs = $probabilities;
        unset($otherProbs[$choice]);
        $runnerUpProb = $otherProbs !== [] ? max($otherProbs) : 0.0;
        $margin = $choiceProb - $runnerUpProb;

        return $choiceProb >= 0.60 || $margin >= 0.15;
    }

    /**
     * @param list<string> $channelSlugs
     */
    private function resolveTargetChannel(AssistantIntent $intent, ?string $targetChoice, array $channelSlugs): ?string
    {
        if ($intent !== AssistantIntent::Summarize) {
            return null;
        }

        if ($targetChoice !== null && $targetChoice !== 'none' && \in_array($targetChoice, $channelSlugs, true)) {
            return $targetChoice;
        }

        return null;
    }
}
