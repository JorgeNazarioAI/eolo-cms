<?php
/**
 * Eolo Web CMS — Sistema de Gestión de Contenidos Propietario
 *
 * @package    EoloWeb
 * @author     Eolo Hosting <soporte@eolohosting.com>
 * @copyright  Copyright (c) 2026 Eolo Hosting (https://eolohosting.com)
 * @license    Licencia Comercial Eolo Hosting. Todos los derechos reservados.
 *
 * Queda prohibida la reproducción, copia, distribución, modificación, reventa
 * o explotación no autorizada de este código fuente o sus partes, por cualquier
 * medio, sin el consentimiento expreso y por escrito de Eolo Hosting.
 */
namespace App\Core;

use App\Controllers\Admin\BaseAdminController;
use App\Models\UserModel;

class Router
{
    protected $routes = [];

    /** Original (pre-regex) route strings, in registration order. */
    protected $rawRoutes = [];

    /** Most recently constructed router — the live instance index.php builds. */
    protected static $current;

    public function __construct(bool $makeCurrent = true)
    {
        if ($makeCurrent) self::$current = $this;
    }

    /** The live router (native + active-App routes). Null before bootstrap. */
    public static function current(): ?self
    {
        return self::$current;
    }

    public function registerCoreRoutes(): void
    {
        $router = $this;
        require __DIR__ . '/routes.php';
    }

    /** @param array{methods?:list<string>,role?:string} $access */
    public function add($route, $handler, array $access = [])
    {
        $methods = array_values(array_unique($access['methods'] ?? []));
        if (array_diff($methods, ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'])) {
            throw new \InvalidArgumentException('Método desconocido en la ruta ' . $route);
        }
        $role = $access['role'] ?? null;
        if ($role !== null && !array_key_exists($role, UserModel::getRoles())) {
            throw new \InvalidArgumentException('Rol desconocido en la ruta ' . $route);
        }
        $this->rawRoutes[] = $route;
        // Convert route like admin/pages/edit/:id to regex
        $pattern = str_replace('/', '\/', $route);
        $pattern = preg_replace('/:([a-z0-9_]+)/', '(?P<\1>[^\/]+)', $pattern);
        $this->routes['/^' . $pattern . '$/i'] = ['route' => $route, 'handler' => $handler, 'methods' => $methods, 'role' => $role];
    }

    public function registeredRoutes(): array
    {
        return array_values($this->routes);
    }

    /**
     * Static first-level path segments reserved by registered routes
     * (native + active Apps). Dynamic segments (":id") are skipped.
     * Returns a lowercase set: ['admin'=>true, 'blog'=>true, ...].
     */
    public function reservedTopLevel(): array
    {
        $set = [];
        foreach ($this->rawRoutes as $route) {
            $route = trim($route, '/');
            if ($route === '') continue;
            $first = explode('/', $route)[0];
            if ($first === '' || str_starts_with($first, ':')) continue;
            $set[mb_strtolower($first)] = true;
        }
        return $set;
    }

    /**
     * Static child segments reserved directly under $prefix.
     * e.g. reservedChildren('blog') => ['buscar'=>true,'categoria'=>true,...].
     * The catch-all "blog/:slug" is skipped (dynamic).
     */
    public function reservedChildren(string $prefix): array
    {
        $prefix = trim($prefix, '/');
        $set = [];
        foreach ($this->rawRoutes as $route) {
            $route = trim($route, '/');
            if (!str_starts_with($route, $prefix . '/')) continue;
            $rest = substr($route, strlen($prefix) + 1);
            $child = explode('/', $rest)[0];
            if ($child === '' || str_starts_with($child, ':')) continue;
            $set[mb_strtolower($child)] = true;
        }
        return $set;
    }

    /**
     * Does $url match any registered route? Read-only — does NOT execute the
     * handler. Matching is case-insensitive, mirroring dispatch().
     */
    public function isReserved(string $url): bool
    {
        $url = trim($url, '/');
        foreach ($this->routes as $pattern => $handler) {
            if (preg_match($pattern, $url)) return true;
        }
        return false;
    }

    public function dispatch($url)
    {
        $url = trim($url, '/');
        if ($url === '')
            $url = 'inicio';

        foreach ($this->routes as $pattern => $route) {
            if (!preg_match($pattern, $url, $matches)) {
                continue;
            }
            if ($route['methods'] && !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', $route['methods'], true)) {
                http_response_code(405);
                header('Allow: ' . implode(', ', $route['methods']));
                return null;
            }
            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[] = $value;
                }
            }
            return $this->executeHandler($route['handler'], $params, $route['role']);
        }

        // 2. Default CMS Page fallback if no route matched
        return $this->executeHandler("PageController@show", [$url]);
    }

    protected function executeHandler($handler, $params = [], ?string $role = null)
    {
        list($controller, $method) = explode('@', $handler);

        // Support for subdirectories (e.g. Admin/PagesController)
        $controller = str_replace('/', '\\', $controller);
        if (str_starts_with($controller, 'App\\')) {
            $controllerClass = $controller;
        } else {
            $controllerClass = "App\\Controllers\\" . $controller;
        }

        if (class_exists($controllerClass)) {
            if ($role !== null && !is_subclass_of($controllerClass, BaseAdminController::class)) {
                throw new \LogicException('La ruta con control de rol requiere un controlador administrativo.');
            }
            $controllerInstance = new $controllerClass();
            if ($role !== null) {
                $controllerInstance->authorizeRoute($role);
            }
            if (method_exists($controllerInstance, $method)) {
                return call_user_func_array([$controllerInstance, $method], $params);
            }
        }

        // 404
        http_response_code(404);
        echo "<h1>404 Not Found</h1>";
    }
}
