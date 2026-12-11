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
namespace App\Core\Apps;

/**
 * HookManager — lightweight actions + filters bus (WordPress-style).
 *
 * The CMS core emits named hooks at key points; Apps subscribe to them in
 * their register() method. Two flavours:
 *
 *   • Actions — fire-and-forget side effects. The return value is ignored.
 *       $hooks->addAction('page.saved', fn($page) => mail(...));
 *       $hooks->doAction('page.saved', $page);
 *
 *   • Filters — transform a value through a chain of callbacks. Each callback
 *     receives the running value as its first argument and MUST return it.
 *       $hooks->addFilter('head.meta', fn($html) => $html . '<meta …>');
 *       $html = $hooks->applyFilters('head.meta', $html);
 *
 * Callbacks are sorted by an integer priority (lower runs first, default 10),
 * matching the convention App developers already know from WordPress.
 *
 * A single shared instance lives behind instance(); the bootstrap passes it to
 * the AppManager so every App talks to the same bus.
 */
final class HookManager
{
    /** @var array<string, array<int, array<int, callable>>> hook => priority => callbacks */
    private array $listeners = [];

    private static ?HookManager $instance = null;

    public static function instance(): HookManager
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /** Register a listener. Used for both actions and filters. */
    public function add(string $hook, callable $cb, int $priority = 10): void
    {
        $this->listeners[$hook][$priority][] = $cb;
    }

    /** Alias for add() — reads better next to an action. */
    public function addAction(string $hook, callable $cb, int $priority = 10): void
    {
        $this->add($hook, $cb, $priority);
    }

    /** Alias for add() — reads better next to a filter. */
    public function addFilter(string $hook, callable $cb, int $priority = 10): void
    {
        $this->add($hook, $cb, $priority);
    }

    /**
     * Fire an action. Extra args are forwarded to every listener. Return
     * values are ignored. A throwing listener is logged and skipped so one
     * bad App can't break the request.
     */
    public function doAction(string $hook, mixed ...$args): void
    {
        foreach ($this->callbacksFor($hook) as $cb) {
            try {
                $cb(...$args);
            } catch (\Throwable $e) {
                app_log('[hooks] action "' . $hook . '" failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * Run $value through every filter listener and return the final result.
     * A listener that throws (or returns null) is skipped and the previous
     * value is preserved, so a faulty App degrades gracefully.
     */
    public function applyFilters(string $hook, mixed $value, mixed ...$args): mixed
    {
        foreach ($this->callbacksFor($hook) as $cb) {
            try {
                $result = $cb($value, ...$args);
                if ($result !== null) {
                    $value = $result;
                }
            } catch (\Throwable $e) {
                app_log('[hooks] filter "' . $hook . '" failed: ' . $e->getMessage());
            }
        }
        return $value;
    }

    /** Whether any listener is registered for a hook. */
    public function has(string $hook): bool
    {
        return !empty($this->listeners[$hook]);
    }

    /** Snapshot of every registered listener (used to scope App registrations). */
    public function snapshot(): array
    {
        return $this->listeners;
    }

    /** Restore a previous snapshot, discarding listeners added since. */
    public function restore(array $snapshot): void
    {
        $this->listeners = $snapshot;
    }

    /** Flatten a hook's listeners into a single priority-ordered list. */
    private function callbacksFor(string $hook): array
    {
        if (empty($this->listeners[$hook])) {
            return [];
        }
        $byPriority = $this->listeners[$hook];
        ksort($byPriority);
        $flat = [];
        foreach ($byPriority as $callbacks) {
            foreach ($callbacks as $cb) {
                $flat[] = $cb;
            }
        }
        return $flat;
    }
}
