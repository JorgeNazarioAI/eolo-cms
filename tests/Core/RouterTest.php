<?php
declare(strict_types=1);

namespace App\Tests\Core;

use App\Core\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testReservedTopLevelAndChildren(): void
    {
        $router = new Router();
        $router->add('blog', 'A@b');
        $router->add('blog/buscar', 'A@c');
        $router->add('admin/pages/edit/:id', 'A@d');

        self::assertSame(['blog' => true, 'admin' => true], $router->reservedTopLevel());
        self::assertSame(['buscar' => true], $router->reservedChildren('blog'));
        self::assertSame(['pages' => true], $router->reservedChildren('admin'));
    }

    public function testSnapshotRestoreDiscardsNewRoutes(): void
    {
        $router = new Router();
        $router->add('home', 'A@b');
        $snapshot = $router->snapshot();

        $router->add('admin/evil', 'X@y');
        self::assertArrayHasKey('admin', $router->reservedTopLevel());

        $router->restore($snapshot);
        self::assertSame(['home' => true], $router->reservedTopLevel());
    }
}
