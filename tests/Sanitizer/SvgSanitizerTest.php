<?php
declare(strict_types=1);

namespace App\Tests\Sanitizer;

use App\Core\Sanitizer\SvgSanitizer;
use PHPUnit\Framework\TestCase;

final class SvgSanitizerTest extends TestCase
{
    public function testValidSvgIsKept(): void
    {
        $result = (new SvgSanitizer())->sanitize(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M0 0h24v24H0z" fill="#000"/></svg>'
        );

        self::assertTrue($result->ok);
        self::assertStringContainsString('<path', $result->markup);
    }

    public function testScriptAndEventHandlersAreRemoved(): void
    {
        $result = (new SvgSanitizer())->sanitize(
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect width="10" height="10" onload="alert(2)"/></svg>'
        );

        self::assertTrue($result->ok);
        self::assertStringNotContainsString('<script', $result->markup);
        self::assertStringNotContainsString('onload', $result->markup);
        self::assertStringContainsString('<rect', $result->markup);
    }

    public function testNonSvgIsRejected(): void
    {
        $result = (new SvgSanitizer())->sanitize('<div>hola</div>');

        self::assertFalse($result->ok);
    }

    public function testOversizedSvgIsRejected(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg">' . str_repeat('<rect/>', 20000) . '</svg>';

        self::assertFalse((new SvgSanitizer())->sanitize($svg)->ok);
    }
}
