<?php
declare(strict_types=1);

namespace App\Tests\Apps;

use App\Core\Apps\AppManager;
use App\Core\Apps\HookManager;
use App\Core\Router;
use PHPUnit\Framework\TestCase;

final class AppCapabilitiesTest extends TestCase
{
    private function manager(): AppManager
    {
        return (new \ReflectionClass(AppManager::class))->newInstanceWithoutConstructor();
    }

    private function enforce(array $manifest, Router $router, HookManager $hooks, array $routerBefore, array $hooksBefore): void
    {
        $method = new \ReflectionMethod(AppManager::class, 'enforceCapabilities');
        $method->setAccessible(true);
        $method->invoke($this->manager(), $manifest, $router, $hooks, $routerBefore, $hooksBefore);
    }

    public function testFrontendRouteWithoutCapabilityIsRolledBack(): void
    {
        $router = new Router();
        $hooks = new HookManager();
        $routerBefore = $router->snapshot();
        $hooksBefore = $hooks->snapshot();

        $router->add('hola', 'X@y');

        try {
            $this->enforce(['capabilities' => ['admin']], $router, $hooks, $routerBefore, $hooksBefore);
            self::fail('Se esperaba una RuntimeException por ruta sin capacidad frontend.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('frontend', $e->getMessage());
        }

        self::assertSame([], $router->reservedTopLevel(), 'La ruta no autorizada debe revertirse.');
    }

    public function testAdminSidebarIsAllowedWithAdminCapability(): void
    {
        $router = new Router();
        $hooks = new HookManager();
        $routerBefore = $router->snapshot();
        $hooksBefore = $hooks->snapshot();

        $hooks->addFilter('admin.sidebar.sections', static fn(array $s): array => $s);

        $this->enforce(['capabilities' => ['admin']], $router, $hooks, $routerBefore, $hooksBefore);

        self::assertTrue($hooks->has('admin.sidebar.sections'));
    }

    public function testHookWithoutCapabilityIsRolledBack(): void
    {
        $router = new Router();
        $hooks = new HookManager();
        $routerBefore = $router->snapshot();
        $hooksBefore = $hooks->snapshot();

        $hooks->addAction('page.saved', static fn(): null => null);

        try {
            $this->enforce(['capabilities' => ['admin']], $router, $hooks, $routerBefore, $hooksBefore);
            self::fail('Se esperaba una RuntimeException por hook sin capacidad hooks.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('hooks', $e->getMessage());
        }

        self::assertFalse($hooks->has('page.saved'), 'El hook no autorizado debe revertirse.');
    }
}
