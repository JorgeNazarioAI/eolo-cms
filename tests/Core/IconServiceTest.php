<?php
declare(strict_types=1);

namespace App\Tests\Core;

use App\Core\IconService;
use PHPUnit\Framework\TestCase;

final class IconServiceTest extends TestCase
{
    public function testParsesFontAwesomeValues(): void
    {
        self::assertSame(
            ['library' => IconService::LIB_FA, 'style' => 'solid', 'name' => 'house'],
            IconService::parse('fa:solid:house')
        );
    }

    public function testParsesExplicitAndLegacyLucide(): void
    {
        self::assertSame(IconService::LIB_LUCIDE, IconService::parse('lucide:menu')['library']);
        self::assertSame(IconService::LIB_LUCIDE, IconService::parse('menu')['library']);
    }

    public function testRejectsInvalidValues(): void
    {
        self::assertNull(IconService::parse(''));
        self::assertNull(IconService::parse('fa:light:house'));   // estilo no permitido
        self::assertNull(IconService::parse('fa:solid:House!'));  // nombre inválido
        self::assertNull(IconService::parse('unknown:thing'));    // prefijo desconocido
        self::assertFalse(IconService::isValid('<script>'));
    }

    public function testSanitizeCanonicalizes(): void
    {
        self::assertSame('fa:brands:github', IconService::sanitize('FA:BRANDS:GITHUB'));
        self::assertSame('lucide:menu', IconService::sanitize('menu'));
        self::assertSame('', IconService::sanitize('bad value!'));
    }

    public function testRenderMarksDecorativeIconsAndEscapesAttributes(): void
    {
        $html = IconService::render('fa:solid:house');
        self::assertStringContainsString('fa-solid fa-house', $html);
        self::assertStringContainsString('aria-hidden="true"', $html);

        $withTitle = IconService::render('fa:solid:house', ['title' => '"><script>alert(1)</script>']);
        self::assertStringNotContainsString('<script>', $withTitle);

        self::assertSame('', IconService::render('nope!'));
    }
}
