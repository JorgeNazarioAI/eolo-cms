<?php

declare (strict_types=1);
namespace App\Apps\EoloCatalog;

use App\Core\Apps\AbstractApp;
use App\Core\Apps\AppContext;
use App\Core\Database;
use App\Core\CacheService;
final class CatalogApp extends AbstractApp
{
    public function onInstall(AppContext $ctx): void
    {
        $base = 'catalogo';
        $suffix = 1;
        while ($this->collision($ctx, $base)) {
            $base = 'catalogo-productos-' . $suffix++;
        }
        $ctx->saveSettings([
            'route_base' => $base,
            'image_limit' => 8,
            'contact_label' => 'Consultar por este producto',
            'contact_url' => '',
        ]);
    }

    private function collision(AppContext $ctx, string $base): bool
    {
        if ($this->hasPublicRoute($ctx, $base)) {
            return false;
        }
        if (isset($ctx->router->reservedTopLevel()[$base])) {
            return true;
        }
        $query = Database::getInstance()->getPdo()->prepare('SELECT id FROM pages WHERE slug = ? LIMIT 1');
        $query->execute([$base]);
        return (bool) $query->fetchColumn();
    }

    private function hasPublicRoute(AppContext $ctx, string $base): bool
    {
        foreach ($ctx->router->registeredRoutes() as $route) {
            if (trim((string) ($route['route'] ?? ''), '/') === trim($base, '/')
                && ($route['handler'] ?? '') === 'App\\Apps\\EoloCatalog\\Controllers\\PublicController@index') {
                return true;
            }
        }
        return false;
    }

    public function onActivate(AppContext $ctx): void
    {
        if ($this->collision($ctx, (new Repository())->config()['route_base'])) {
            throw new \DomainException('La ruta guardada del catálogo está ocupada. Resuelve la colisión antes de activar.');
        }
        (new CacheService())->clearAll();
    }

    public function onDeactivate(AppContext $ctx): void
    {
        (new CacheService())->clearAll();
    }

    public function register(AppContext $ctx): void
    {
        $ctx->registerViews();
        $ctx->sidebarItem([
            'key' => 'app.eolo-catalog',
            'label' => 'Catálogo',
            'icon' => 'shopping-bag',
            'url' => $ctx->url('admin/apps/eolo-catalog'),
            'tooltip' => 'Productos y categorías',
        ]);
        $admin = 'App\Apps\EoloCatalog\Controllers\AdminController';
        foreach ([
            '' => 'index',
            '/edit/:id' => 'edit',
            '/new' => 'create',
            '/save/:id' => 'save',
            '/publish/:id' => 'publish',
            '/archive/:id' => 'archive',
            '/duplicate/:id' => 'duplicate',
            '/preview/:id' => 'preview',
            '/search' => 'search',
            '/settings' => 'settings',
            '/category' => 'category',
        ] as $path => $action) {
            $write = in_array($action, [
                'save',
                'publish',
                'archive',
                'duplicate',
                'settings',
                'category',
            ], true);
            $ctx->router->add('admin/apps/eolo-catalog' . $path, $admin . '@' . $action, ['methods' => [$write ? 'POST' : 'GET'], 'role' => 'EDITOR']);
        }
        $base = (new Repository())->config()['route_base'];
        if ($this->collision($ctx, $base)) {
            throw new \DomainException('Ruta del catálogo ocupada.');
        }
        $front = 'App\Apps\EoloCatalog\Controllers\PublicController';
        if (!$this->hasPublicRoute($ctx, $base)) {
            $ctx->router->add($base, $front . '@index', ['methods' => ['GET']]);
            $ctx->router->add($base . '/:id', $front . '@show', ['methods' => ['GET']]);
        }
    }
}
