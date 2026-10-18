<?php

declare(strict_types=1);

namespace App\Ai;

use App\Service\LlmService;
use Symfony\AI\Platform\Result\ToolCall;

final readonly class ConfirmationStreamHandler
{
    public function __construct(
        private LlmService $llmService,
        private ToolRegistry $toolRegistry,
        private PseudoToolCallParser $pseudoCallParser,
    ) {}

    /**
     * @param list<string> $results
     * @param list<ToolCall> $uniqueCalls
     * @return \Generator<string>
     */
    public function stream(
        string $originalPrompt,
        array $results,
        array $uniqueCalls,
    ): \Generator {
        $confirmationPrompt = $this->buildConfirmationPrompt($originalPrompt, $results);
        $confirmationSystemPrompt = $this->buildConfirmationSystemPrompt();

        $buffered = '';
        $isJsonOrCode = null;

        foreach ($this->llmService->generateTextStream($confirmationPrompt, $confirmationSystemPrompt) as $chunk) {
            if ($isJsonOrCode === null) {
                $buffered .= $chunk;
                $trimmed = ltrim($buffered);
                if ($trimmed === '') {
                    continue;
                }

                $firstChar = $trimmed[0];
                if ($firstChar === '{' || $firstChar === '`' || $firstChar === '[') {
                    $isJsonOrCode = true;
                    continue;
                }

                $isJsonOrCode = false;
                yield $buffered;
                $buffered = '';
                continue;
            }

            if ($isJsonOrCode) {
                $buffered .= $chunk;
                continue;
            }

            yield $chunk;
        }

        if ($isJsonOrCode === true || $isJsonOrCode === null) {
            yield $this->buildFallbackMessage($uniqueCalls, $buffered);
        }
    }

    /**
     * @param list<ToolCall> $uniqueCalls
     */
    public function buildFallbackMessage(array $uniqueCalls, string $rawText): string
    {
        $call = $this->findConfirmationCall($uniqueCalls);
        if ($call === null && '' !== trim($rawText)) {
            $call = $this->pseudoCallParser->parse($rawText);
        }

        if ($call === null) {
            return "Une action a été préparée et nécessite votre confirmation. Vous pouvez cliquer sur le bouton ci-dessous ou répondre simplement 'ok'.";
        }

        $toolName = $call->getName();
        $args = $call->getArguments();

        if ($toolName === 'schedule_reminder') {
            $text = is_string($args['reminderText'] ?? null) ? trim((string) $args['reminderText']) : 'votre rappel';
            $delay = is_numeric($args['delayMinutes'] ?? null) ? (int) $args['delayMinutes'] : null;
            if ($delay !== null && $delay > 0) {
                return sprintf(
                    "J'ai préparé votre rappel pour « %s » dans %d minute%s. Souhaitez-vous le confirmer ?",
                    $text,
                    $delay,
                    $delay > 1 ? 's' : '',
                );
            }

            return sprintf("J'ai préparé votre rappel pour « %s ». Souhaitez-vous le confirmer ?", $text);
        }

        if ($toolName === 'create_poll') {
            $question = is_string($args['question'] ?? null) ? trim((string) $args['question']) : 'votre sondage';

            return sprintf("J'ai préparé le sondage « %s ». Souhaitez-vous le confirmer ?", $question);
        }

        return sprintf("L'action « %s » a été préparée. Souhaitez-vous la confirmer ?", $toolName);
    }

    /**
     * @param list<ToolCall> $uniqueCalls
     */
    private function findConfirmationCall(array $uniqueCalls): ?ToolCall
    {
        foreach ($uniqueCalls as $call) {
            $tool = $this->toolRegistry->get($call->getName());
            if ($tool !== null && $tool->requiresConfirmation()) {
                return $call;
            }
        }

        if ($uniqueCalls !== []) {
            return $uniqueCalls[0];
        }

        return null;
    }

    public function buildConfirmationSystemPrompt(): string
    {
        return (
            "Tu es 'Assistant Roquette', un assistant virtuel d'aide dédié à l'application Roquette.\n"
            . "Une action a été configurée et est en attente de confirmation de l'utilisateur.\n"
            . "Ton rôle est UNIQUEMENT de rédiger un message court, clair et poli en français pour expliquer ce qui a été préparé et inviter l'utilisateur à confirmer l'action.\n"
            . "RÈGLES ABSOLUES :\n"
            . "- Ne génère JAMAIS d'appel d'outil, de JSON, de code ni de bloc Markdown de code (```).\n"
            . "- Réponds exclusivement en texte naturel en français."
        );
    }

    /**
     * @param list<string> $results
     */
    public function buildConfirmationPrompt(string $originalPrompt, array $results): string
    {
        return (
            "Une action demandée nécessite une confirmation de l'utilisateur :\n"
            . implode("\n", $results)
            . "\n\nDemande de l'utilisateur :\n"
            . $originalPrompt
            . "\n\nRédige un message court et poli en français pour expliquer ce qui a été préparé et demander à l'utilisateur de confirmer (en cliquant sur le bouton de confirmation ou en répondant simplement 'ok'). N'appelle aucun outil et n'écris aucun code."
        );
    }
}
