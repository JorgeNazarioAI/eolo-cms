<?php
declare(strict_types=1);

namespace App\Tests\Core;

use App\Core\HtmlSanitizer;
use PHPUnit\Framework\TestCase;

final class HtmlSanitizerTest extends TestCase
{
    public function testScriptsAndEventHandlersAreRemoved(): void
    {
        $clean = HtmlSanitizer::clean(
            '<p>hola<script>alert(1)</script><img src="x" onerror="alert(2)"></p>'
        );

        self::assertStringNotContainsString('<script', $clean);
        self::assertStringNotContainsString('onerror', $clean);
        self::assertStringContainsString('hola', $clean);
    }

    public function testJavascriptUrisAreRemoved(): void
    {
        $clean = HtmlSanitizer::clean('<a href="javascript:alert(1)">link</a>');

        self::assertStringNotContainsString('javascript:', $clean);
        self::assertStringContainsString('link', $clean);
    }

    public function testAllowedMarkupIsKept(): void
    {
        $clean = HtmlSanitizer::clean('<p><strong>ok</strong> <a href="https://example.com">link</a></p>');

        self::assertStringContainsString('<strong>ok</strong>', $clean);
        self::assertStringContainsString('href="https://example.com"', $clean);
    }

    public function testOnlyKnownVideoProvidersMayBeFramed(): void
    {
        $clean = HtmlSanitizer::clean(
            '<iframe src="https://www.youtube.com/embed/abc"></iframe><iframe src="https://evil.example/x"></iframe>'
        );

        self::assertStringContainsString('youtube.com/embed/abc', $clean);
        self::assertStringNotContainsString('evil.example', $clean);
    }

    public function testUnsupportedElementsAreStripped(): void
    {
        $clean = HtmlSanitizer::clean('<figure><figcaption>cap</figcaption></figure><mark>hl</mark>');

        self::assertStringNotContainsString('<figure', $clean);
        self::assertStringNotContainsString('<mark', $clean);
    }

    public function testIframeAllowAttributesAreStripped(): void
    {
        $clean = HtmlSanitizer::clean(
            '<iframe src="https://www.youtube.com/embed/abc" allowfullscreen allow="autoplay"></iframe>'
        );

        self::assertStringNotContainsString('allowfullscreen', $clean);
        self::assertStringNotContainsString('allow=', $clean);
    }
}
