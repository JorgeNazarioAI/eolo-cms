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

use ArrayAccess;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;

/**
 * Provides the `app.*` global that templates read for the current request:
 *   app.user      — session user snapshot (or null)
 *   app.csp_nonce — per-request CSP nonce
 *   app.flash     — one-shot session flash payload
 *   app.query     — sanitized $_GET map for query-string flags
 *
 * Implemented as a lazy ArrayAccess object: each `{{ app.query }}` access
 * reads the CURRENT $_GET / $_SESSION, not a cached snapshot from when the
 * Twig environment was first built. This matters for tests that set $_GET
 * between renders and for long-lived FPM processes.
 */
class AppGlobalsExtension extends AbstractExtension implements GlobalsInterface
{
    public function getGlobals(): array
    {
        return ['app' => new AppContext()];
    }
}

/**
 * Lazy snapshot of per-request state. Twig resolves `app.query` to
 * offsetGet('query'), which always reads $_GET fresh.
 */
class AppContext implements ArrayAccess
{
    public function offsetExists($key): bool
    {
        return in_array($key, ['user', 'csp_nonce', 'flash', 'query', 'lang'], true);
    }

    public function offsetGet($key): mixed
    {
        return match ($key) {
            'user'      => $this->currentUser(),
            'csp_nonce' => csp_nonce(),
            'flash'     => $this->consumeFlash(),
            'query'     => $this->sanitizeQuery(),
            'lang'      => \App\Core\LanguageService::getCurrentLang(),
            default     => null,
        };
    }

    public function offsetSet($key, $value): void { /* read-only */ }
    public function offsetUnset($key): void       { /* read-only */ }

    private function currentUser(): ?array
    {
        if (empty($_SESSION['user_id'])) return null;
        return [
            'id'    => (int) $_SESSION['user_id'],
            'name'  => $_SESSION['user_name']  ?? '',
            'email' => $_SESSION['user_email'] ?? '',
            'role'  => $_SESSION['user_role']  ?? '',
        ];
    }

    private function consumeFlash(): ?array
    {
        if (empty($_SESSION['flash'])) return null;
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return is_array($flash) ? $flash : ['message' => (string) $flash];
    }

    /** Flatten any nested $_GET into a string map; arrays become ''. */
    private function sanitizeQuery(): array
    {
        $out = [];
        foreach ($_GET ?? [] as $k => $v) {
            if (!is_string($k)) continue;
            $out[$k] = is_scalar($v) ? (string) $v : '';
        }
        return $out;
    }
}
