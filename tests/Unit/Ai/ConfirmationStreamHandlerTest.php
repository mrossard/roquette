<?php

declare(strict_types=1);

namespace App\Tests\Unit\Ai;

use App\Ai\ConfirmationStreamHandler;
use App\Ai\PseudoToolCallParser;
use App\Ai\ToolRegistry;
use App\Service\LlmService;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Platform\Result\ToolCall;

class ConfirmationStreamHandlerTest extends TestCase
{
    public function testFallbackMessageForScheduleReminder(): void
    {
        $llmService = $this->createStub(LlmService::class);
        $toolRegistry = new ToolRegistry([new ConfirmationFakeTool()]);
        $parser = new PseudoToolCallParser($toolRegistry);
        $handler = new ConfirmationStreamHandler($llmService, $toolRegistry, $parser);

        $call = new ToolCall('1', 'schedule_reminder', [
            'reminderText' => 'Prendre mes médicaments',
            'delayMinutes' => 30,
        ]);

        $message = $handler->buildFallbackMessage([$call], '');
        static::assertSame(
            "J'ai préparé votre rappel pour « Prendre mes médicaments » dans 30 minutes. Souhaitez-vous le confirmer ?",
            $message,
        );
    }

    public function testFallbackMessageForCreatePoll(): void
    {
        $llmService = $this->createStub(LlmService::class);
        $toolRegistry = new ToolRegistry([new ConfirmationFakeTool()]);
        $parser = new PseudoToolCallParser($toolRegistry);
        $handler = new ConfirmationStreamHandler($llmService, $toolRegistry, $parser);

        $call = new ToolCall('1', 'create_poll', [
            'question' => 'Pizza ou sushi ce midi ?',
        ]);

        $message = $handler->buildFallbackMessage([$call], '');
        static::assertSame(
            "J'ai préparé le sondage « Pizza ou sushi ce midi ? ». Souhaitez-vous le confirmer ?",
            $message,
        );
    }

    public function testStreamsTextDirectlyWhenNormalText(): void
    {
        $llmService = $this->createMock(LlmService::class);
        $llmService
            ->expects($this->once())
            ->method('generateTextStream')
            ->willReturn(
                (static function () {
                    yield '  ';
                    yield "J'ai configuré ";
                    yield 'votre rappel.';
                })(),
            );

        $toolRegistry = new ToolRegistry([new ConfirmationFakeTool()]);
        $parser = new PseudoToolCallParser($toolRegistry);
        $handler = new ConfirmationStreamHandler($llmService, $toolRegistry, $parser);

        $call = new ToolCall('1', 'confirm_tool', []);
        $chunks = iterator_to_array($handler->stream('Rappelle moi', ['action préparée'], [$call]));

        static::assertSame(["  J'ai configuré ", 'votre rappel.'], $chunks);
    }

    public function testInterceptsJsonAndEmitsFallback(): void
    {
        $llmService = $this->createMock(LlmService::class);
        $llmService
            ->expects($this->once())
            ->method('generateTextStream')
            ->willReturn(
                (static function () {
                    yield "{\n  \"name\": \"schedule_reminder\"";
                    yield ",\n  \"arguments\": {\"reminderText\": \"Dormir\", \"delayMinutes\": 60}\n}";
                })(),
            );

        $toolRegistry = new ToolRegistry([new ConfirmationFakeTool()]);
        $parser = new PseudoToolCallParser($toolRegistry);
        $handler = new ConfirmationStreamHandler($llmService, $toolRegistry, $parser);

        $call = new ToolCall('1', 'schedule_reminder', [
            'reminderText' => 'Dormir',
            'delayMinutes' => 60,
        ]);
        $chunks = iterator_to_array($handler->stream('Rappelle moi', ['action préparée'], [$call]));

        static::assertCount(1, $chunks);
        static::assertSame(
            "J'ai préparé votre rappel pour « Dormir » dans 60 minutes. Souhaitez-vous le confirmer ?",
            $chunks[0],
        );
    }
}
