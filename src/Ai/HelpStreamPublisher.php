<?php

declare(strict_types=1);

namespace App\Ai;

use App\Entity\User;
use App\Service\MessageFormatter;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

final readonly class HelpStreamPublisher
{
    public function __construct(
        private HubInterface $hub,
        private MessageFormatter $messageFormatter,
        private Environment $twig,
        private \App\Service\MercurePublisher $mercurePublisher,
        private ?TranslatorInterface $translator = null,
    ) {}

    public function getPersonalTopic(User $user): string
    {
        return $this->mercurePublisher->getUserTopic($user);
    }

    /**
     * Publishes a formatted status/progress markdown message.
     */
    public function publishStatus(
        string $topic,
        string $helpMessageId,
        string $statusMarkdown,
        string $channelSlug,
    ): void {
        $html = $this->messageFormatter->format($statusMarkdown);
        $this->publishHtml($topic, $helpMessageId, $html, $channelSlug);
    }

    /**
     * Publishes an intermediate streaming chunk using lightweight fast rendering.
     */
    public function publishStreamChunk(
        string $topic,
        string $helpMessageId,
        string $prefix,
        string $accumulatedText,
        string $channelSlug,
    ): void {
        $html = $this->renderStreamingChunk($prefix . $accumulatedText);
        $this->publishHtml($topic, $helpMessageId, $html, $channelSlug);
    }

    /**
     * Publishes the final stream message with full markdown formatting and optional tool confirmation button.
     */
    public function publishStreamText(
        string $topic,
        string $helpMessageId,
        string $prefix,
        string $accumulatedText,
        string $channelSlug,
        #[\SensitiveParameter]
        ?string $confirmationToken = null,
    ): void {
        $html = $this->messageFormatter->format($prefix . $accumulatedText);

        if ($confirmationToken !== null) {
            $html .= $this->twig->render('dashboard/_tool_confirmation.html.twig', [
                'token' => $confirmationToken,
            ]);
        }

        $this->publishHtml($topic, $helpMessageId, $html, $channelSlug);
    }

    /**
     * Publishes a standard error message when LLM processing fails.
     */
    public function publishError(string $topic, string $helpMessageId, string $channelSlug): void
    {
        $errorKey = "Désolé, une erreur est survenue lors de la communication avec le robot d'aide. Veuillez réessayer dans un instant.";
        $errorMessage = $this->translator !== null ? $this->translator->trans($errorKey) : $errorKey;
        $errorHtml =
            '<p style="color: var(--accent-red, #ff5b5b);">'
            . htmlspecialchars($errorMessage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</p>';

        $this->publishHtml($topic, $helpMessageId, $errorHtml, $channelSlug);
    }

    /**
     * Publishes raw HTML to the Mercure topic.
     */
    public function publishHtml(string $topic, string $helpMessageId, string $html, string $channelSlug): void
    {
        $renderedHtml = $this->twig->render('dashboard/_help_message_update.html.twig', [
            'helpMessageId' => $helpMessageId,
            'html' => $html,
            'timestamp' => new \DateTime(),
            'channelSlug' => $channelSlug,
        ]);

        $update = new Update($topic, $renderedHtml, true, null, 'help_stream_update');

        $this->hub->publish($update);
    }

    private function renderStreamingChunk(string $text): string
    {
        return nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }
}
