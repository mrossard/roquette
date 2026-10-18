<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Formatter;

use App\Service\Formatter\HtmlDecorator;
use PHPUnit\Framework\TestCase;

class HtmlDecoratorTest extends TestCase
{
    public function testDecoratesPreAndCodeBlocks(): void
    {
        $decorator = new HtmlDecorator();

        $html = '<pre><code>$x = 1;</code></pre>';
        $decorated = $decorator->decorate($html);

        static::assertStringContainsString('<pre class="message-code-block">', $decorated);
    }

    public function testDecoratesInlineCode(): void
    {
        $decorator = new HtmlDecorator();

        $html = '<p>Code: <code>$x = 1;</code></p>';
        $decorated = $decorator->decorate($html);

        static::assertStringContainsString('<code class="message-inline-code">$x = 1;</code>', $decorated);
    }

    public function testDecoratesExternalLinksWithTargetBlank(): void
    {
        $decorator = new HtmlDecorator();

        $html = '<p><a href="https://example.com">Site</a></p>';
        $decorated = $decorator->decorate($html);

        static::assertStringContainsString(
            '<a href="https://example.com" target="_blank" rel="noopener noreferrer">Site</a>',
            $decorated,
        );
    }

    public function testPreservesInternalLinksWithoutTargetBlank(): void
    {
        $decorator = new HtmlDecorator();

        $html = '<p><a href="/channels/general?jumpTo=42">Message</a> and <a href="#feed-item-42">Anchor</a></p>';
        $decorated = $decorator->decorate($html);

        static::assertStringContainsString(
            '<a href="/channels/general?jumpTo=42" hx-boost="false">Message</a>',
            $decorated,
        );
        static::assertStringContainsString('<a href="#feed-item-42" hx-boost="false">Anchor</a>', $decorated);
        static::assertStringNotContainsString('target="_blank"', $decorated);
    }

    public function testDecoratesInlineImagesForLightbox(): void
    {
        $decorator = new HtmlDecorator();

        $html = '<p><img src="https://example.com/photo.jpg" alt="Photo de vacances"></p>';
        $decorated = $decorator->decorate($html);

        static::assertStringContainsString('class="message-inline-image"', $decorated);
        static::assertStringContainsString('onclick="openExternalImageLightbox(this.src)"', $decorated);
        static::assertStringContainsString('alt="Photo de vacances"', $decorated);
        static::assertStringNotContainsString('openLightbox', $decorated);
    }

    public function testDecoratesInlineImagesDoesNotInjectAltIntoJs(): void
    {
        $decorator = new HtmlDecorator();

        $html = '<p><img src="https://example.com/photo.jpg" alt="test\');alert(1);//"></p>';
        $decorated = $decorator->decorate($html);

        preg_match('/onclick="([^"]*)"/', $decorated, $matches);
        static::assertSame('openExternalImageLightbox(this.src)', $matches[1] ?? null);
    }

    public function testDecoratesListsAndBlockquotes(): void
    {
        $decorator = new HtmlDecorator();

        $html = '<ul><li>Item</li></ul><ol><li>Item 1</li></ol><blockquote>Citation</blockquote>';
        $decorated = $decorator->decorate($html);

        static::assertStringContainsString('<ul class="message-list">', $decorated);
        static::assertStringContainsString('<ol class="message-list">', $decorated);
        static::assertStringContainsString('<blockquote class="message-quote">', $decorated);
    }
}
