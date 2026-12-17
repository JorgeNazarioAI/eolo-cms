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
/**
 * Global Helpers — registered from index.php
 */

if (!function_exists('e')) {
    /**
     * Escape a value for safe HTML output.
     * Use everywhere you echo user-controlled or DB content into HTML.
     */
    function e($value)
    {
        if ($value === null) return '';
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('e_attr')) {
    /**
     * Escape for HTML attributes. Same as e() but explicit for clarity at call sites.
     */
    function e_attr($value)
    {
        return e($value);
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token()
    {
        return \App\Core\Session::csrfToken();
    }
}

if (!function_exists('csrf_field')) {
    /**
     * Emit hidden CSRF input. Use inside every <form method="POST">.
     */
    function csrf_field()
    {
        return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('csrf_check')) {
    /**
     * Constant-time CSRF verification. Returns bool.
     */
    function csrf_check($token)
    {
        return \App\Core\Session::verifyCsrf($token);
    }
}

if (!function_exists('csp_nonce')) {
    /**
     * Per-request CSP nonce. Generated once on first call and reused so that
     * every <script>/<style> block in the same response shares the same nonce
     * (otherwise the browser would reject scripts whose nonce doesn't match
     * the CSP header).
     *
     * Echo it raw in attribute context: nonce="<?= csp_nonce() ?>"
     */
    function csp_nonce()
    {
        if (!isset($GLOBALS['__csp_nonce'])) {
            $GLOBALS['__csp_nonce'] = base64_encode(random_bytes(16));
        }
        return $GLOBALS['__csp_nonce'];
    }
}

if (!function_exists('app_log')) {
    /**
     * Append a line to storage/logs/app.log. Falls back silently if dir not writable.
     */
    function app_log($message, $context = [])
    {
        try {
            $dir = (defined('EOLO_RUNTIME_STORAGE') ? EOLO_RUNTIME_STORAGE : APPROOT . '/storage') . '/logs';
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $file = $dir . '/app.log';
            $line = '[' . date('Y-m-d H:i:s') . '] '
                  . '[' . ($_SERVER['REMOTE_ADDR'] ?? 'cli') . '] '
                  . (is_string($message) ? $message : json_encode($message));
            if (!empty($context)) {
                $line .= ' ' . json_encode($context, JSON_UNESCAPED_UNICODE);
            }
            @file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        } catch (\Throwable $e) {
            // never throw from logger
        }
    }
}
