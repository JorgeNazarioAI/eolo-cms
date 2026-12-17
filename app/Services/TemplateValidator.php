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

/**
 * Pure validators for the template subsystem — no FS, no DB.
 *
 *   - All public methods accept primitive inputs and return bool / array of
 *     reasons. They are easy to unit-test and free of side effects.
 *   - Anything that touches disk lives in Exporter/Installer.
 *
 * Threat model:
 *   - Zip Slip:        path traversal during extraction.
 *   - Slug traversal:  malicious slug in template.json places the folder
 *                      outside storage/templates/ via `../`.
 *   - MIME spoofing:   client-declared content-type ignored.
 *   - Section types:   a future template references a section type the
 *                      current install does not know — INSERT would crash
 *                      with FK/constraint errors, not a friendly message.
 *   - Checksum:        ZIP truncated mid-upload silently corrupts JSON.
 */
final class TemplateValidator
{
    /** Hard upper bound for a template's slug. Matches the DB column length. */
    public const MAX_SLUG_LEN = 100;

    /** Strict slug pattern: lowercase alnum + hyphens, no leading hyphen. */
    private const SLUG_RX = '/^[a-z0-9][a-z0-9-]{0,99}$/';

    /** Media served by the template importer must match both bytes and extension. */
    private const UPLOAD_EXTENSIONS = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/gif' => ['gif'],
        'image/webp' => ['webp'],
        'image/svg+xml' => ['svg'],
        'video/mp4' => ['mp4'],
        'video/webm' => ['webm'],
        'video/ogg' => ['ogv', 'ogg'],
        'video/quicktime' => ['mov'],
        'video/x-msvideo' => ['avi'],
        'video/x-matroska' => ['mkv'],
    ];

    // ── Slug ───────────────────────────────────────────────────────────────

    public static function isValidSlug(string $slug): bool
    {
        // basename strips any traversal attempt before the regex even fires —
        // belt-and-suspenders against `.../etc/passwd` style payloads.
        if ($slug !== basename($slug)) return false;
        return (bool) preg_match(self::SLUG_RX, $slug);
    }

    /** Normalize a free-form name into a valid slug. */
    public static function slugify(string $input): string
    {
        $s = strtolower(trim($input));
        if (class_exists(\Transliterator::class)) {
            $t = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
            if ($t) $s = (string) $t->transliterate($s);
        }
        $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
        $s = trim($s, '-');
        $s = substr($s, 0, self::MAX_SLUG_LEN);
        if ($s === '' || !preg_match('/^[a-z0-9]/', $s)) {
            $s = 'plantilla-' . substr(bin2hex(random_bytes(4)), 0, 8);
        }
        return $s;
    }

    // ── Manifest ───────────────────────────────────────────────────────────

    /**
     * Validate the shape + values of a decoded template.json.
     * Returns [] if OK, otherwise a list of human-readable reasons.
     *
     * @return string[]
     */
    public static function validateManifest($manifest): array
    {
        $errs = [];

        if (!is_array($manifest)) {
            return ['manifest_not_object'];
        }
        foreach (['name', 'slug', 'version'] as $req) {
            if (empty($manifest[$req]) || !is_string($manifest[$req])) {
                $errs[] = "missing_required:$req";
            }
        }
        if (isset($manifest['slug']) && is_string($manifest['slug'])
            && !self::isValidSlug($manifest['slug'])) {
            $errs[] = 'invalid_slug';
        }
        if (isset($manifest['name']) && mb_strlen((string) $manifest['name']) > 150) {
            $errs[] = 'name_too_long';
        }
        if (isset($manifest['section_types'])) {
            if (!is_array($manifest['section_types'])) {
                $errs[] = 'section_types_not_array';
            } else {
                foreach ($manifest['section_types'] as $t) {
                    if (!is_string($t) || !\App\Core\SectionSchema::isPersistable($t)) {
                        $errs[] = 'unsupported_section_type:' . (is_string($t) ? $t : '(non-string)');
                    }
                }
            }
        }
        if (isset($manifest['scope']) && !is_array($manifest['scope'])) {
            $errs[] = 'scope_not_object';
        }
        if (isset($manifest['database_sha256'])
            && !preg_match('/^[a-f0-9]{64}$/', (string) $manifest['database_sha256'])) {
            $errs[] = 'database_sha256_malformed';
        }
        return $errs;
    }

    /** Keep only the settings keys included in the template export contract. */
    public static function designSettings(array $settings): array
    {
        return array_intersect_key($settings, array_flip(TemplateExporter::DESIGN_SETTINGS_KEYS));
    }

    public static function usesComposition(array $database): bool
    {
        foreach ($database['sections'] ?? [] as $section) {
            if (!is_array($section)) continue;
            $parent = $section['parent_section_id'] ?? null;
            if (($section['type'] ?? '') === \App\Core\PageCompositionContract::ROW_TYPE
                || ($parent !== null && $parent !== '') || !empty($section['parent_slot'])) {
                return true;
            }
        }
        return false;
    }

    /** Validate actual section rows even when the manifest omits its type list. */
    public static function validateDatabase(array $database): array
    {
        $errors = [];
        $pageIds = [];
        $sectionIds = [];
        $sectionsByPage = [];
        foreach (['pages', 'sections', 'reusable_sections', 'forms', 'media', 'custom_icons', 'nav_menus', 'settings'] as $key) {
            if (isset($database[$key]) && !is_array($database[$key])) $errors[] = 'invalid_payload:' . $key;
        }
        if ($errors) return $errors;
        foreach (self::designSettings($database['settings'] ?? []) as $key => $value) {
            if (!is_string($value) || !self::isJson($value)) {
                $errors[] = 'invalid_design_setting:' . $key;
            } elseif ($key === BrandColorLibrary::KEY) {
                try {
                    BrandColorLibrary::normalize(json_decode($value, true));
                } catch (\DomainException) {
                    $errors[] = 'invalid_design_setting:' . $key;
                }
            }
        }
        foreach ($database['pages'] ?? [] as $row) {
            if (is_array($row)) $pageIds[(int) ($row['id'] ?? 0)] = true;
        }
        unset($pageIds[0]);
        foreach (['sections', 'reusable_sections'] as $table) {
            foreach ($database[$table] ?? [] as $row) {
                if (!is_array($row)) {
                    $errors[] = 'invalid_section_row:' . $table;
                    continue;
                }
                $type = is_array($row) ? ($row['type'] ?? null) : null;
                if (!is_string($type) || !\App\Core\SectionSchema::isPersistable($type)) {
                    $errors[] = 'unsupported_section_type:' . (is_string($type) ? $type : '(missing)');
                    continue;
                }
                if ($table === 'sections' && !isset($pageIds[(int) ($row['page_id'] ?? 0)])) {
                    $errors[] = 'section_missing_page:' . (int) ($row['id'] ?? 0);
                }
                if ($table === 'sections') {
                    $id = (int) ($row['id'] ?? 0);
                    if ($id > 0) {
                        if (isset($sectionIds[$id])) $errors[] = 'duplicate_section_id:' . $id;
                        $sectionIds[$id] = true;
                    }
                    $pageId = (int) ($row['page_id'] ?? 0);
                    $sectionsByPage[$pageId][] = $row;
                }
                foreach (['content_json', 'settings_json'] as $field) {
                    if (isset($row[$field]) && (!is_string($row[$field]) || !self::isJson($row[$field]))) {
                        $errors[] = 'invalid_section_json:' . (int) ($row['id'] ?? 0) . ':' . $field;
                    }
                }
            }
        }
        foreach ($sectionsByPage as $pageId => $sections) {
            $hasComposition = false;
            foreach ($sections as $section) {
                if (($section['type'] ?? '') === \App\Core\PageCompositionContract::ROW_TYPE
                    || !empty($section['parent_section_id']) || !empty($section['parent_slot'])) {
                    $hasComposition = true;
                    break;
                }
            }
            if (!$hasComposition) continue; // Version 1 flat templates remain valid.

            foreach ($sections as $section) {
                $id = (int) ($section['id'] ?? 0);
                if ($id < 1) $errors[] = 'composition_section_id_missing:' . $pageId;
                if (isset($section['sort_order']) && (!is_numeric($section['sort_order'])
                    || (int) $section['sort_order'] < 0 || (int) $section['sort_order'] > \App\Core\PageCompositionContract::MAX_NODES)) {
                    $errors[] = 'composition_sort_order_invalid:' . $id;
                }
                if (isset($section['is_enabled']) && (!is_numeric($section['is_enabled'])
                    || !in_array((int) $section['is_enabled'], [0, 1], true)
                    || (string) (int) $section['is_enabled'] !== (string) $section['is_enabled'])) {
                    $errors[] = 'composition_enabled_invalid:' . $id;
                }
            }
            if (count(array_filter($sections, static fn (array $row): bool =>
                (int) ($row['page_id'] ?? 0) === (int) $pageId && (int) ($row['id'] ?? 0) > 0
            )) !== count($sections)) {
                continue;
            }
            $compositionErrors = (new \App\Services\PageCompositionService())->validate($sections);
            foreach ($compositionErrors as $field => $_message) {
                $errors[] = 'invalid_composition:' . $pageId . ':' . $field;
            }
        }
        return array_values(array_unique($errors));
    }

    private static function isJson(string $json): bool
    {
        json_decode($json, true);
        return json_last_error() === JSON_ERROR_NONE;
    }

    public static function sha256(string $data): string
    {
        return hash('sha256', $data);
    }

    public static function checksumMatches(string $data, string $expectedHex): bool
    {
        return hash_equals(strtolower($expectedHex), self::sha256($data));
    }

    // ── Zip Slip + path containment ────────────────────────────────────────

    /**
     * Returns true if $candidate, once resolved, falls strictly inside $jail.
     * Both should be canonicalized via realpath when possible. When the
     * candidate doesn't yet exist on disk (typical during extraction), the
     * caller should pass the lexically-joined path so this method's syntactic
     * check still rejects `../` escapes before any file is written.
     */
    public static function isInside(string $jail, string $candidate): bool
    {
        $jail = rtrim($jail, '/\\') . DIRECTORY_SEPARATOR;
        // realpath returns false for non-existent paths — fall back to lexical.
        $resolved = realpath($candidate);
        if ($resolved === false) {
            $resolved = self::lexicalResolve($candidate);
        }
        $jailReal = realpath(rtrim($jail, DIRECTORY_SEPARATOR));
        if ($jailReal === false) {
            $jailReal = self::lexicalResolve($jail);
        }
        return strpos($resolved, rtrim($jailReal, '/\\') . DIRECTORY_SEPARATOR) === 0;
    }

    /**
     * Lexical (no FS) path resolution. Collapses .. and . segments. Used when
     * the target file does not yet exist, so realpath() returns false.
     */
    public static function lexicalResolve(string $path): string
    {
        $abs = $path !== '' && $path[0] === DIRECTORY_SEPARATOR;
        $segs = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $seg) {
            if ($seg === '' || $seg === '.') continue;
            if ($seg === '..') { array_pop($segs); continue; }
            $segs[] = $seg;
        }
        return ($abs ? DIRECTORY_SEPARATOR : '') . implode(DIRECTORY_SEPARATOR, $segs);
    }

    /**
     * Audit a zip's central directory before extracting. Returns errors for:
     *   - entries pointing outside the (eventual) extraction dir,
     *   - absolute paths,
     *   - symlink entries (we never want them in templates).
     *
     * @return string[]
     */
    public static function auditZipEntries(\ZipArchive $zip, string $extractTo): array
    {
        $errs = [];
        $extractTo = rtrim(realpath($extractTo) ?: $extractTo, '/\\') . DIRECTORY_SEPARATOR;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);
            if ($entry === false || self::hasUnsafeZipAttributes($zip, $i)) {
                $errs[] = 'invalid_entry_metadata:' . $i;
                continue;
            }
            if ($entry === '' || $entry[0] === '/' || str_contains($entry, '\\') || preg_match('/^[a-z]:/i', $entry)) {
                $errs[] = "absolute_entry:$entry";
                continue;
            }
            if (strpos($entry, "\0") !== false) {
                $errs[] = "null_byte:$entry";
                continue;
            }
            $target = $extractTo . $entry;
            if (!self::isInside($extractTo, $target)) {
                $errs[] = "zip_slip:$entry";
            }
        }
        return $errs;
    }

    /** Treat unreadable metadata as unsafe. */
    public static function hasUnsafeZipAttributes(\ZipArchive $zip, int $index): bool
    {
        return !$zip->getExternalAttributesIndex($index, $os, $attributes)
            || ($os === \ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000);
    }

    // ── Misc ───────────────────────────────────────────────────────────────

    public static function isAllowedUploadMime(string $mime): bool
    {
        return isset(self::UPLOAD_EXTENSIONS[$mime]);
    }

    /**
     * Lexicographic version comparison ("1.2.0" <= "2.0.0").
     * Returns true if $available satisfies $required (i.e., is >=).
     */
    public static function isAllowedUploadFile(string $extension, string $mime): bool
    {
        return in_array($extension, self::UPLOAD_EXTENSIONS[$mime] ?? [], true);
    }

    public static function meetsMinVersion(string $available, string $required): bool
    {
        return version_compare($available, $required, '>=');
    }
}
