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

class Router
{
    protected $routes = [];

    /** Original (pre-regex) route strings, in registration order. */
    protected $rawRoutes = [];

    /** Most recently constructed router — the live instance index.php builds. */
    protected static $current;

    public function __construct()
    {
        self::$current = $this;
    }

    /** The live router (native + active-App routes). Null before bootstrap. */
    public static function current(): ?self
    {
        return self::$current;
    }

    public function add($route, $handler)
    {
        $this->rawRoutes[] = $route;
        // Convert route like admin/pages/edit/:id to regex
        $pattern = str_replace('/', '\/', $route);
        $pattern = preg_replace('/:([a-z0-9_]+)/', '(?P<\1>[^\/]+)', $pattern);
        $this->routes['/^' . $pattern . '$/i'] = $handler;
    }

    /**
     * In-memory route state, used to scope registrations (e.g. App
     * capability enforcement) and roll them back on violation.
     *
     * @return array{routes: array, rawRoutes: array}
     */
    public function snapshot(): array
    {
        return ['routes' => $this->routes, 'rawRoutes' => $this->rawRoutes];
    }

    /** @param array{routes: array, rawRoutes: array} $snapshot */
    public function restore(array $snapshot): void
    {
        $this->routes = $snapshot['routes'];
        $this->rawRoutes = $snapshot['rawRoutes'];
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

        // 1. Check static & dynamic routes
        foreach ($this->routes as $pattern => $handler) {
            if (preg_match($pattern, $url, $matches)) {
                $params = [];
                foreach ($matches as $key => $value) {
                    if (is_string($key)) {
                        $params[] = $value;
                    }
                }
                return $this->executeHandler($handler, $params);
            }
        }

        // 2. Default CMS Page fallback if no route matched
        return $this->executeHandler("PageController@show", [$url]);
    }

    protected function executeHandler($handler, $params = [])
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
            $controllerInstance = new $controllerClass();
            if (method_exists($controllerInstance, $method)) {
                return call_user_func_array([$controllerInstance, $method], $params);
            }
        }

        // 404
        http_response_code(404);
        echo "<h1>404 Not Found</h1>";
    }
}
