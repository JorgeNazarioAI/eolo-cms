<?php
declare(strict_types=1);

namespace App\Tests\Apps;

use App\Controllers\Admin\AppsController;
use PHPUnit\Framework\TestCase;

/**
 * The generic App settings endpoint must never persist the whole $_POST:
 * only well-formed keys/values, filtered by the App's optional schema.
 */
final class AppSettingsPayloadTest extends TestCase
{
    private function clean(array $raw, array $manifest = []): array
    {
        $controller = (new \ReflectionClass(AppsController::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(AppsController::class, 'cleanSettingsPayload');
        $method->setAccessible(true);

        return $method->invoke($controller, $raw, $manifest);
    }

    public function testCsrfAndInvalidKeysAreDropped(): void
    {
        $out = $this->clean(['csrf_token' => 'x', 'ok' => '1', 'bad key' => '2']);

        self::assertSame(['ok' => '1'], $out);
    }

    public function testSchemaFiltersUndeclaredKeys(): void
    {
        $out = $this->clean(
            ['a' => '1', 'b' => '2'],
            ['settings' => ['a' => ['type' => 'string']]]
        );

        self::assertSame(['a' => '1'], $out);
    }

    public function testDepthIsCapped(): void
    {
        $out = $this->clean(['a' => ['b' => ['c' => ['d' => ['e' => 'x']]]]]);

        self::assertSame(['a' => ['b' => ['c' => ['d' => ['e' => null]]]]], $out);
    }

    public function testLongStringsAreTruncated(): void
    {
        $out = $this->clean(['t' => str_repeat('x', 12000)]);

        self::assertSame(10000, strlen($out['t']));
    }
}
