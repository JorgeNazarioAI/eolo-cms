<?php
declare(strict_types=1);

namespace App\Tests\Core;

use App\Core\Apps\HookManager;
use PHPUnit\Framework\TestCase;

final class HookManagerTest extends TestCase
{
    public function testFiltersRunByPriority(): void
    {
        $hooks = new HookManager();
        $hooks->addFilter('demo', static fn(string $v): string => $v . 'b');
        $hooks->addFilter('demo', static fn(string $v): string => $v . 'a', 5);

        self::assertSame('ab', $hooks->applyFilters('demo', ''));
    }

    public function testActionsReceiveArguments(): void
    {
        $hooks = new HookManager();
        $seen = [];
        $hooks->addAction('demo', static function ($a, $b) use (&$seen): void {
            $seen = [$a, $b];
        });

        $hooks->doAction('demo', 'x', 42);

        self::assertSame(['x', 42], $seen);
    }

    public function testSnapshotRestoreDiscardsNewListeners(): void
    {
        $hooks = new HookManager();
        $hooks->addAction('keep', static fn(): null => null);
        $snapshot = $hooks->snapshot();

        $hooks->addAction('drop', static fn(): null => null);
        self::assertTrue($hooks->has('drop'));

        $hooks->restore($snapshot);
        self::assertTrue($hooks->has('keep'));
        self::assertFalse($hooks->has('drop'));
    }

    public function testThrowingListenerDoesNotBreakTheChain(): void
    {
        $hooks = new HookManager();
        $hooks->addFilter('demo', static function (): void {
            throw new \RuntimeException('boom');
        });
        $hooks->addFilter('demo', static fn(string $v): string => $v . 'ok', 20);

        self::assertSame('ok', $hooks->applyFilters('demo', ''));
    }
}
