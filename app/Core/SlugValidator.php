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

use App\Core\Apps\AppManager;
use App\Core\Apps\HookManager;
use PDOException;

/**
 * Cross-namespace slug collision detector for the CMS.
 *
 * A slug lives inside a URL *namespace* determined by its content type:
 *   - page  → "/{slug}"
 *   - post  → "/blog/{slug}"
 *   - form  → "/form/{slug}"
 *
 * A candidate collides only with things sharing its namespace:
 *   1. Reserved routes (native + active Apps) — derived from the live Router,
 *      so the set stays correct as Apps are activated/deactivated.
 *   2. Rows already owning that slug in the namespace's table (UNIQUE-backed).
 *   3. An enabled redirect whose from_path equals the candidate's full path.
 *
 * Matching is case-insensitive to mirror the Router's `/i` patterns.
 * `inicio` is intentionally allowed for pages: it is the home page the
 * HomeController loads via getBySlug('inicio').
 */
class SlugValidator
{
    /** type => [namespace prefix, table, soft-delete column or null]. */
    private const TYPES = [
        'page' => ['prefix' => '',      'table' => 'pages',      'soft' => 'deleted_at'],
        'post' => ['prefix' => 'blog/', 'table' => 'blog_posts', 'soft' => 'deleted_at'],
        'form' => ['prefix' => 'form/', 'table' => 'forms',      'soft' => null],
    ];

    private $db;
    private \App\Core\Router $router;

    public function __construct(?\App\Core\Router $router = null)
    {
        $this->db = \App\Core\Database::getInstance();
        $this->router = $router ?? Router::current() ?? $this->loadRoutesForCli();
    }

    /** Register the same routes without dispatching a request or altering App status. */
    private function loadRoutesForCli(): Router
    {
        $router = new Router(false);
        $router->registerCoreRoutes();
        if ($this->db->getPdo()->query("SHOW TABLES LIKE 'apps'")->fetchColumn()) {
            (new AppManager())->boot($router, new HookManager(), deactivateOnFailure: false);
        }
        $router->add('maintenance-access', 'HomeController@maintenanceAccess');
        return $router;
    }

    /** Normalize a slug: lowercase, kebab-case, ascii-ish. */
    public static function normalize(string $slug): string
    {
        $slug = trim($slug);
        if (function_exists('iconv')) {
            $tx = @iconv('UTF-8', 'ASCII//TRANSLIT', $slug);
            if ($tx !== false) $slug = $tx;
        }
        $slug = mb_strtolower($slug);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        return trim($slug, '-');
    }

    /**
     * @return array{available:bool, slug:string, reason:?string, suggested:string[]}
     * reason ∈ system_route | taken | redirect | empty | null
     */
    public function check(string $rawSlug, string $type = 'page', ?int $excludeId = null): array
    {
        $type = isset(self::TYPES[$type]) ? $type : 'page';
        $slug = self::normalize($rawSlug);

        if ($slug === '') {
            return ['available' => false, 'slug' => '', 'reason' => 'empty', 'suggested' => []];
        }

        $reason = $this->collision($slug, $type, $excludeId);
        if ($reason === null) {
            return ['available' => true, 'slug' => $slug, 'reason' => null, 'suggested' => []];
        }

        return [
            'available' => false,
            'slug'      => $slug,
            'reason'    => $reason,
            'suggested' => $this->suggest($slug, $type, $excludeId),
        ];
    }

    /** First collision reason for $slug, or null if free. */
    private function collision(string $slug, string $type, ?int $excludeId): ?string
    {
        $cfg    = self::TYPES[$type];
        $prefix = $cfg['prefix'];

        // 1. Reserved system/App routes within this namespace.
        if ($prefix === '') {
            if ($slug !== 'inicio' && isset($this->router->reservedTopLevel()[$slug])) {
                return 'system_route';
            }
        } else {
            $parent = rtrim($prefix, '/');
            if (isset($this->router->reservedChildren($parent)[$slug])) {
                return 'system_route';
            }
        }

        // 2. Already owned in this namespace's table (UNIQUE-backed: check ALL
        //    rows incl. soft-deleted, since the DB constraint blocks them too).
        $pdo = $this->db->getPdo();
        $query = $pdo->prepare("SELECT id FROM {$cfg['table']} WHERE LOWER(slug) = :s"
            . ($excludeId !== null ? " AND id != :ex" : "") . " LIMIT 1");
        $params = $excludeId === null ? ['s' => $slug] : ['s' => $slug, 'ex' => $excludeId];
        $query->execute($params);
        if ($query->fetchColumn() !== false) return 'taken';

        // 3. An enabled redirect already claims this full path.
        $fullPath = '/' . ($prefix . $slug);
        try {
            $query = $pdo->prepare('SELECT id FROM redirects WHERE from_path = ? AND is_enabled = 1 LIMIT 1');
            $query->execute([$fullPath]);
            if ($query->fetchColumn() !== false) return 'redirect';
        } catch (PDOException $e) {
            // The redirects table is optional until the schema migration is applied.
            if ($e->getCode() !== '42S02') throw $e;
        }

        return null;
    }

    /**
     * Deterministic, re-validated suggestions. Each candidate is run back
     * through collision() so we never suggest an occupied slug.
     */
    public function suggest(string $slug, string $type, ?int $excludeId, int $max = 3): array
    {
        $out  = [];
        $seed = [];

        // Context-aware semantic seed for system-route clashes.
        $semantic = [
            'blog'  => ['blog-pagina', 'nuestro-blog', 'sobre-el-blog'],
            'admin' => ['panel-administracion', 'admin-info'],
            'form'  => ['formulario', 'contacto'],
        ];
        if (isset($semantic[$slug])) $seed = $semantic[$slug];

        // Numeric fallbacks always available.
        foreach (range(2, 50) as $n) {
            $suffix = '-' . $n;
            $seed[] = rtrim(substr($slug, 0, 200 - strlen($suffix)), '-') . $suffix;
        }

        foreach ($seed as $cand) {
            $cand = self::normalize($cand);
            if ($cand === '' || in_array($cand, $out, true)) continue;
            if ($this->collision($cand, $type, $excludeId) === null) {
                $out[] = $cand;
                if (count($out) >= $max) break;
            }
        }
        return $out;
    }

    /**
     * Backend save-guard: return a guaranteed-free slug. Use right before
     * INSERT/UPDATE so a bypassed JS layer can never persist a collision.
     */
    public function resolve(string $rawSlug, string $type = 'page', ?int $excludeId = null): string
    {
        $type = isset(self::TYPES[$type]) ? $type : 'page';
        $r = $this->check(substr(self::normalize($rawSlug), 0, 200), $type, $excludeId);
        if ($r['available']) return $r['slug'];
        if (!empty($r['suggested'])) return $r['suggested'][0];
        // Check even randomly generated candidates before returning one.
        $base = rtrim(substr($r['slug'], 0, 193), '-') ?: $type;
        for ($i = 0; $i < 5; $i++) {
            $candidate = $base . '-' . bin2hex(random_bytes(3));
            if ($this->collision($candidate, $type, $excludeId) === null) return $candidate;
        }
        throw new \DomainException('No se encontró un slug disponible.');
    }
}
