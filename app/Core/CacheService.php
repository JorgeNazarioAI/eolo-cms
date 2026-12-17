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
    // Invalidate earlier HTML so cached pages receive the updated brand header.
    private const PAGE_KEY_PREFIX = 'public_html_v5:';

    private $cacheDir;

    public function __construct()
    {
        $this->cacheDir = (defined('EOLO_RUNTIME_STORAGE') ? EOLO_RUNTIME_STORAGE : APPROOT . '/storage') . '/cache/pages/';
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
        
        $modified = @filemtime($file);
        if ($modified !== false && ($modified + $ttl) > time()) {
            return @file_get_contents($file);
        }
        
        return false;
    }

    public function set($key, $content)
    {
        $file = $this->cacheDir . md5($key) . '.cache';
        // Write on the same filesystem so readers only see a complete entry.
        $temporary = @tempnam($this->cacheDir, '.pending-');
        if ($temporary === false) {
            return false;
        }
        try {
            if (realpath(dirname($temporary)) !== realpath($this->cacheDir)) {
                return false;
            }
            $written = @file_put_contents($temporary, $content);
            if ($written !== strlen($content) || !@rename($temporary, $file)) {
                return false;
            }

            return $written;
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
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
