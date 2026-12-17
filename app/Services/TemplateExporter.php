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
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\SectionMedia;
use ZipArchive;

/**
 * Captures the current site's design surface into a portable template ZIP.
 *
 * Scope (per product decision):
 *   - live pages/sections and saved working versions of unpublished drafts
 *   - media referenced by any selected entity (whether section JSON, blog
 *     featured image, or custom icon source)
 *   - referenced form definitions and global blocks, plus custom icon sources
 *   - nav_menus (active, with page_id refs preserved for remap)
 *   - settings: blog_settings, brand_colors, footer, menu_style, seo, whatsapp
 *   - blog DESIGN only — i.e. blog_settings — NOT blog_posts / categories /
 *     tags / comments (these are content, never exported)
 *
 * Files inside the ZIP:
 *   /template.json    — manifest (name, slug, scope, section_types, sha256)
 *   /database.json    — pages, sections, forms, global blocks, media and design
 *   /screenshot.png   — optional, caller-supplied
 *   /uploads/{id}/... — media bytes keyed by source ID, including SVG icons
 */
final class TemplateExporter
{
    /**
     * Settings keys that belong to "design" (visual + UX defaults).
     * Anything per-installation (smtp, maintenance, audit, config_general,
     * config_language) is deliberately excluded.
     */
    public const DESIGN_SETTINGS_KEYS = [
        'blog_settings', 'brand_colors', 'brand_menu_styles', 'catalog_design', BrandColorLibrary::KEY, 'footer', 'menu_style', 'seo', 'whatsapp',
    ];

    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    /**
     * Build a template ZIP from the current site.
     *
     * @param array $opts {
     *     name:          string  human-readable template name (required)
     *     slug:          string  url-safe id (required)
     *     description:   string
     *     author:        string
     *     version:       string  template version (defaults to 1.0.0)
     *     scope:         array<string, bool>  which sections to include
     *     screenshot:    string|null  optional path to a PNG to embed
     *     cms_version:   string  current CMS version (caller passes through)
     * }
     * @return string Absolute path of the produced ZIP under storage/templates/.
     */
    public function export(array $opts): string
    {
        $slug = (string) ($opts['slug'] ?? '');
        if (!TemplateValidator::isValidSlug($slug)) {
            throw new \InvalidArgumentException('Slug inválido para plantilla.');
        }

        $scope = array_replace([
            'pages'          => true,
            'sections'       => true,
            'blog_settings'  => true,
            'branding'       => true,
            'custom_icons'   => true,
            'nav_menus'      => true,
            'settings_other' => true, // footer, seo, whatsapp, menu_style
        ], (array) ($opts['scope'] ?? []));

        // Sections always need their owning pages in the portable package.
        if ($scope['sections']) $scope['pages'] = true;

        // ── Working dir under storage/templates/{slug}/ ────────────────────
        $base = dirname(__DIR__, 2) . '/storage/templates/' . $slug;
        if (is_dir($base)) {
            self::rrmdir($base);
        }
        mkdir($base . '/uploads', 0775, true);

        // ── Snapshot ───────────────────────────────────────────────────────
        $payload = [
            'pages'        => [],
            'sections'     => [],
            'reusable_sections' => [],
            'forms'        => [],
            'media'        => [],
            'custom_icons' => [],
            'nav_menus'    => [],
            'settings'     => [],
        ];

        $mediaIdsNeeded = [];

        if ($scope['pages']) {
            $payload['pages'] = $this->fetchAllAsArrays(
                "SELECT id, title, slug, status, layout, meta_title, meta_desc,
                        publish_at, unpublish_at, created_at
                   FROM pages
                  WHERE deleted_at IS NULL
                  ORDER BY id ASC"
            );
        }
        if ($scope['sections']) {
            $parentColumns = $this->hasColumn('sections', 'parent_section_id')
                && $this->hasColumn('sections', 'parent_slot')
                ? 's.parent_section_id, s.parent_slot, '
                : 'NULL AS parent_section_id, NULL AS parent_slot, ';
            $sectionOrder = $this->hasColumn('sections', 'parent_section_id')
                ? 's.parent_section_id IS NOT NULL, s.parent_section_id, s.parent_slot, s.sort_order, s.id'
                : 's.sort_order, s.id';
            $payload['sections'] = $this->fetchAllAsArrays(
                "SELECT s.id, s.page_id, {$parentColumns} s.title, s.type, s.sort_order, s.is_enabled,
                        r.id AS reusable_id,
                        COALESCE(r.settings_json, s.settings_json) AS settings_json,
                        COALESCE(r.content_json, s.content_json) AS content_json
                   FROM sections s
                   JOIN pages p ON p.id = s.page_id AND p.deleted_at IS NULL
                   LEFT JOIN reusable_sections r ON r.id = s.reusable_id
                  WHERE s.deleted_at IS NULL
                  ORDER BY s.page_id, {$sectionOrder}"
            );
            $this->includeSavedDrafts($payload);
            $reusableIds = [];
            $formIds = [];
            foreach ($payload['sections'] as $section) {
                $this->collectMedia($section['content_json'], $mediaIdsNeeded);
                $this->collectMedia($section['settings_json'], $mediaIdsNeeded);
                if (!empty($section['reusable_id'])) $reusableIds[(int) $section['reusable_id']] = true;
                if ($section['type'] === 'custom_form') {
                    $content = json_decode($section['content_json'] ?? '{}', true);
                    if (!empty($content['selected_form_id'])) $formIds[(int) $content['selected_form_id']] = true;
                }
            }
            $blocks = [];
            foreach (array_keys($reusableIds) as $id) {
                $rows = $this->fetchAllAsArrays(
                    'SELECT id, name, type, content_json, settings_json FROM reusable_sections WHERE id=?', [$id]
                );
                if ($rows) $blocks[$id] = $rows[0];
            }
            foreach ($payload['sections'] as &$section) {
                $id = (int) ($section['reusable_id'] ?? 0);
                $block = $blocks[$id] ?? null;
                if ($block && isset($section['global_hash'])
                    && $section['global_hash'] !== PageRevisionService::globalHash($block)) {
                    $section['reusable_id'] = null;
                }
                unset($section['global_hash'], $section['global_pending'], $section['reusable_name']);
            }
            unset($section);
            $referenced = array_fill_keys(array_filter(array_column($payload['sections'], 'reusable_id')), true);
            $payload['reusable_sections'] = array_values(array_intersect_key($blocks, $referenced));
            // Ship form definitions, never deliveries, submissions or recipients.
            $formModel = new \App\Models\FormModel($this->db);
            foreach (array_keys($formIds) as $id) {
                $row = $formModel->findById($id);
                if (!$row) continue;
                $form = array_intersect_key((array) $row, array_flip([
                    'id', 'title', 'slug', 'description', 'success_message', 'is_enabled', 'retention_days', 'theme_json',
                ]));
                $form['fields'] = $this->rowsToArrays($formModel->listFields($id));
                $this->collectMedia($form['theme_json'] ?? null, $mediaIdsNeeded);
                $payload['forms'][] = $form;
            }
        }
        if ($scope['custom_icons']) {
            $payload['custom_icons'] = $this->fetchAllAsArrays(
                "SELECT id, slug, label, media_id, mime, sanitized_markup,
                        width_px, height_px, use_current_color
                   FROM custom_icons
                  WHERE deleted_at IS NULL
                  ORDER BY id ASC"
            );
            foreach ($payload['custom_icons'] as $ic) {
                if (!empty($ic['media_id'])) $mediaIdsNeeded[(int) $ic['media_id']] = true;
            }
        }
        if ($scope['nav_menus']) {
            $payload['nav_menus'] = $this->fetchAllAsArrays(
                "SELECT id, label, url, sort_order, is_active, parent_id,
                        page_id, icon, target_blank
                   FROM nav_menus
                  WHERE deleted_at IS NULL
                  ORDER BY sort_order ASC, id ASC"
            );
        }

        // Settings — split by scope flag.
        $settingsKeys = [];
        if ($scope['blog_settings'])  $settingsKeys[] = 'blog_settings';
        if ($scope['branding']) {
            $settingsKeys[] = 'brand_colors';
            $settingsKeys[] = 'brand_menu_styles';
            $settingsKeys[] = 'catalog_design';
            $settingsKeys[] = BrandColorLibrary::KEY;
        }
        if ($scope['settings_other']) {
            $settingsKeys = array_merge($settingsKeys, ['footer', 'menu_style', 'seo', 'whatsapp']);
        }
        $settingsKeys = array_values(array_unique($settingsKeys));
        if ($settingsKeys) {
            $placeholders = implode(',', array_fill(0, count($settingsKeys), '?'));
            $this->db->query("SELECT `key`, `value` FROM settings WHERE `key` IN ($placeholders)");
            foreach ($settingsKeys as $i => $k) $this->db->bind($i + 1, $k);
            foreach ($this->db->resultSet() ?: [] as $row) {
                // store raw JSON string so install side can REPLACE INTO verbatim
                $payload['settings'][$row->key] = $row->value;
            }
        }

        if ($scope['sections']) {
            $libraryJson = $payload['settings'][BrandColorLibrary::KEY] ?? null;
            if (!$scope['branding']) {
                $this->db->query('SELECT value FROM settings WHERE `key` = :key');
                $this->db->bind(':key', BrandColorLibrary::KEY);
                $libraryJson = $this->db->single()->value ?? null;
            }
            $library = BrandColorLibrary::fromStorage(is_string($libraryJson) ? json_decode($libraryJson, true) : null);
            foreach (['sections', 'reusable_sections'] as $table) {
                foreach ($payload[$table] as &$section) {
                    if ($section['type'] === 'two_column' && is_string($section['settings_json'] ?? null)) {
                        $section['settings_json'] = BrandColorLibrary::sectionFallbacks($section['settings_json'], $library);
                    }
                }
                unset($section);
            }
        }

        // ── Resolve and copy media files for the IDs we touched ───────────
        if ($mediaIdsNeeded) {
            $ids = array_keys($mediaIdsNeeded);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $this->db->query(
                "SELECT id, file_path, url, thumb_url, alt, title, mime, kind, size, folder_id
                   FROM media WHERE id IN ($placeholders)"
            );
            foreach ($ids as $i => $id) $this->db->bind($i + 1, $id);
            $payload['media'] = $this->rowsToArrays($this->db->resultSet() ?: []);

            foreach ($payload['media'] as &$media) {
                $media['archive_path'] = $this->copyMediaInto($media, $base);
                // Keep host-specific filesystem paths out of new packages.
                unset($media['file_path']);
            }
            unset($media);
        }

        // ── Manifest ───────────────────────────────────────────────────────
        $sectionTypes = array_values(array_unique(array_map(
            fn($s) => (string) $s['type'],
            array_merge($payload['sections'], $payload['reusable_sections'])
        )));

        $databaseJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($databaseJson)) {
            throw new \RuntimeException('Failed to encode database.json');
        }
        $manifest = [
            'name'             => (string) ($opts['name'] ?? $slug),
            'slug'             => $slug,
            'description'      => (string) ($opts['description'] ?? ''),
            'author'           => (string) ($opts['author'] ?? ''),
            'version'          => (string) ($opts['version'] ?? '1.0.0'),
            'min_cms_version'  => (string) ($opts['cms_version'] ?? '1.0.0'),
            'schema_version'   => '20261108.0',
            'section_types'    => $sectionTypes,
            'scope'            => $scope,
            'database_sha256'  => TemplateValidator::sha256($databaseJson),
            'created_at'       => date('c'),
        ];

        file_put_contents($base . '/template.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        file_put_contents($base . '/database.json', $databaseJson);

        if (!empty($opts['screenshot']) && is_file($opts['screenshot'])) {
            copy($opts['screenshot'], $base . '/screenshot.png');
            $manifest['screenshot'] = 'screenshot.png';
            // re-write manifest with screenshot ref
            file_put_contents($base . '/template.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        // ── Build ZIP next to the working dir ──────────────────────────────
        $zipPath = $base . '.zip';
        if (file_exists($zipPath)) unlink($zipPath);

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("No se pudo crear ZIP: $zipPath");
        }
        self::addDirToZip($zip, $base, '');
        if (!$zip->close()) throw new \RuntimeException('No se pudo terminar el ZIP de la plantilla.');

        return $zipPath;
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /** @return array<int, array<string,mixed>> */
    private function fetchAllAsArrays(string $sql, array $binds = []): array
    {
        $stmt = $this->db->getPdo()->prepare($sql);
        $stmt->execute($binds);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function rowsToArrays(array $rows): array
    {
        return array_map(fn($r) => (array) $r, $rows);
    }

    /** A saved draft has no live revision to export. Published pages use their live rows. */
    private function includeSavedDrafts(array &$payload): void
    {
        $rows = $this->fetchAllAsArrays(
            "SELECT w.page_id, w.payload_json FROM page_working_versions w
             JOIN pages p ON p.id=w.page_id WHERE p.status='DRAFT' AND p.deleted_at IS NULL"
        );
        if (!$rows) return;
        $drafts = [];
        foreach ($rows as $row) {
            $drafts[(int) $row['page_id']] = json_decode($row['payload_json'], true, 512, JSON_THROW_ON_ERROR);
        }
        $publishedSections = array_column($payload['sections'], null, 'id');
        $payload['sections'] = array_values(array_filter($payload['sections'],
            static fn ($row) => !isset($drafts[(int) $row['page_id']])));
        $nextId = max([0, ...array_keys($publishedSections)]) + 1;

        $draftIds = [];
        foreach ($payload['pages'] as $page) {
            $draft = $drafts[(int) $page['id']] ?? null;
            if (!$draft) continue;
            foreach ($draft['sections'] as $section) {
                if (!empty($section['deleted_at'])) continue;
                $sourceId = (int) ($section['id'] ?? 0);
                $live = $publishedSections[$sourceId] ?? null;
                $draftIds[(int) $page['id']][$sourceId] = $live ? $sourceId : $nextId++;
            }
        }

        foreach ($payload['pages'] as &$page) {
            $draft = $drafts[(int) $page['id']] ?? null;
            if (!$draft) continue;
            $page = array_replace($page, array_intersect_key($draft['page'], $page));
            $page['status'] = 'DRAFT';
            foreach ($draft['sections'] as $section) {
                if (!empty($section['deleted_at'])) continue;
                // Draft-only IDs are local to their page. Use unique ZIP IDs.
                $sourceId = (int) $section['id'];
                $section['id'] = $draftIds[(int) $page['id']][$sourceId] ?? $nextId++;
                $section['page_id'] = $page['id'];
                $parentId = $section['parent_section_id'] ?? null;
                $parentKey = $parentId === null || $parentId === '' ? 0 : (int) $parentId;
                $section['parent_section_id'] = $parentKey !== 0
                    ? ($draftIds[(int) $page['id']][$parentKey] ?? $parentKey)
                    : null;
                $section['parent_slot'] = empty($section['parent_section_id']) ? null : ($section['parent_slot'] ?? null);
                // A draft override should not replace the library's live content.
                if (!empty($section['global_pending'])) $section['reusable_id'] = null;
                $payload['sections'][] = $section;
            }
        }
        unset($page);
        usort($payload['sections'], static fn ($a, $b) =>
            [(int) $a['page_id'], empty($a['parent_section_id']) ? 0 : 1, (int) ($a['parent_section_id'] ?? 0), (string) ($a['parent_slot'] ?? ''), (int) $a['sort_order'], (int) $a['id']]
            <=> [(int) $b['page_id'], empty($b['parent_section_id']) ? 0 : 1, (int) ($b['parent_section_id'] ?? 0), (string) ($b['parent_slot'] ?? ''), (int) $b['sort_order'], (int) $b['id']]);
    }

    private function hasColumn(string $table, string $column): bool
    {
        if (!in_array($table, ['sections'], true) || !in_array($column, ['parent_section_id', 'parent_slot'], true)) return false;
        try {
            $statement = $this->db->getPdo()->query("SHOW COLUMNS FROM `{$table}` LIKE " . $this->db->getPdo()->quote($column));
            return (bool) $statement->fetch();
        } catch (\Throwable) { return false; }
    }

    private function collectMedia(?string $json, array &$bucket): void
    {
        foreach (SectionMedia::idsFrom($json) as $id) $bucket[$id] = true;
    }

    /** Unique archive paths keep identical basenames from overwriting each other. */
    private function copyMediaInto(array $media, string $stagingDir): string
    {
        $publicRoot = defined('PUBLICROOT') ? PUBLICROOT : dirname(__DIR__, 2);
        $urlPath = (string) parse_url((string) ($media['url'] ?? ''), PHP_URL_PATH);
        $source = (string) ($media['file_path'] ?? '');
        if (!is_file($source)) $source = $publicRoot . $urlPath;
        if (!is_file($source)) {
            throw new \RuntimeException('No se encontró el archivo del medio #' . (int) $media['id']);
        }
        $name = basename($urlPath ?: $source);
        $relative = 'uploads/' . (int) $media['id'] . '/' . $name;
        $destination = $stagingDir . '/' . $relative;
        mkdir(dirname($destination), 0775, true);
        if (!copy($source, $destination)) {
            throw new \RuntimeException('No se pudo copiar el medio #' . (int) $media['id']);
        }
        return $relative;
    }

    private static function addDirToZip(ZipArchive $zip, string $sourceDir, string $zipPrefix): void
    {
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $file) {
            /** @var \SplFileInfo $file */
            if (!$file->isFile()) continue;
            $rel = ltrim(str_replace($sourceDir, '', $file->getPathname()), '/\\');
            $entry = $zipPrefix === '' ? $rel : ($zipPrefix . '/' . $rel);
            $zip->addFile($file->getPathname(), $entry);
        }
    }

    private static function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) return;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            /** @var \SplFileInfo $f */
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }
}
