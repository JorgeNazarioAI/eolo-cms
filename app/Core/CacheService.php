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

class CacheService
{
    // Ignore legacy HTML entries, which can contain stale nonces, CSRF tokens
    // or markup rendered before the text fields were escaped.
    private const PAGE_KEY_PREFIX = 'public_html_v2:';

    private $cacheDir;

    public function __construct()
    {
        $this->cacheDir = APPROOT . '/storage/cache/pages/';
        if (!is_dir($this->cacheDir)) {
            mkdir($this->cacheDir, 0755, true);
        }
    }

    public static function canSharePage(string $method): bool
    {
        $query = $_GET;
        unset($query['url']); // The router's own path parameter is in the cache key.

        return $method === 'GET'
            && $query === []
            && !Session::hasExistingCookie()
            && session_status() === PHP_SESSION_NONE
            && empty($_SESSION);
    }

    public function getPage(string $key, int $ttl = 86400): string|false
    {
        $cached = $this->get(self::PAGE_KEY_PREFIX . $key, $ttl);
        if ($cached === false) {
            return false;
        }

        [$nonce, $html] = array_pad(explode("\n", $cached, 2), 2, '');
        if ($html === '' || !preg_match('/\A[A-Za-z0-9+\/]{22}==\z/', $nonce)) {
            return false;
        }

        // Only replace the random nonce that was issued when this HTML was
        // rendered. A fixed public placeholder could also appear in content.
        return str_replace($nonce, csp_nonce(), $html);
    }

    public function setPage(string $key, string $html): void
    {
        $this->set(self::PAGE_KEY_PREFIX . $key, csp_nonce() . "\n" . $html);
    }

    public function get($key, $ttl = 86400) // Default 24h
    {
        $file = $this->cacheDir . md5($key) . '.cache';
        
        if (file_exists($file) && (filemtime($file) + $ttl) > time()) {
            return file_get_contents($file);
        }
        
        return false;
    }

    public function set($key, $content)
    {
        $file = $this->cacheDir . md5($key) . '.cache';
        return file_put_contents($file, $content);
    }

    public function delete($key)
    {
        $file = $this->cacheDir . md5($key) . '.cache';
        if (file_exists($file)) {
            unlink($file);
            return true;
        }
        return false;
    }

    public function clearAll()
    {
        $files = glob($this->cacheDir . '*.cache');
        if ($files) {
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}
