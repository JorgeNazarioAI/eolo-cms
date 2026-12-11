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

/**
 * Library-agnostic icon resolver — Módulo de Iconografía.
 *
 * The CMS stores an icon as a single compact string. Three shapes are valid:
 *
 *   "box"               legacy — a bare name is treated as Lucide
 *   "lucide:box"        explicit Lucide
 *   "fa:solid:house"    Font Awesome  (style ∈ solid | regular | brands)
 *
 * Keeping the value a plain string means no schema change: it drops into the
 * existing nav_menus.icon column and the JSON `icon` keys untouched, and every
 * icon already stored (bare Lucide names) keeps rendering exactly as before.
 *
 * render() is the single place that turns a stored value into markup, so
 * adding a future provider (Heroicons, Material…) stays a localized change.
 */
class IconService
{
    public const LIB_FA     = 'fa';
    public const LIB_LUCIDE = 'lucide';
    public const LIB_CUSTOM = 'custom';

    /** Font Awesome Free styles. */
    private const FA_STYLES = ['solid', 'regular', 'brands'];

    /** Icon name: lowercase, starts alphanumeric, then alphanumeric/hyphen. */
    private const NAME_RE = '/^[a-z0-9][a-z0-9-]*$/';

    /** Custom slug regex: same shape, capped at 80 chars to match DB. */
    private const CUSTOM_SLUG_RE = '/^[a-z0-9][a-z0-9-]{0,79}$/';

    /** Request-scoped manifest cache (read once from disk). */
    private static ?array $customManifest = null;

    /** Attributes render() is allowed to emit on the <i> element. */
    private const ALLOWED_ATTRS = [
        'class', 'style', 'id', 'title', 'data-lucide',
        'aria-hidden', 'aria-label', 'role', 'width', 'height',
    ];

    /**
     * Parse a stored value into its parts, or null when empty/invalid.
     *
     * @return array{library:string,style:string,name:string}|null
     */
    public static function parse(string $value): ?array
    {
        $value = strtolower(trim($value));
        if ($value === '') {
            return null;
        }

        // Font Awesome — "fa:style:name"
        if (str_starts_with($value, 'fa:')) {
            $parts = explode(':', $value);
            if (count($parts) !== 3) {
                return null;
            }
            [, $style, $name] = $parts;
            if (!in_array($style, self::FA_STYLES, true) || !preg_match(self::NAME_RE, $name)) {
                return null;
            }
            return ['library' => self::LIB_FA, 'style' => $style, 'name' => $name];
        }

        // Explicit Lucide — "lucide:name"
        if (str_starts_with($value, 'lucide:')) {
            $name = substr($value, 7);
            return preg_match(self::NAME_RE, $name)
                ? ['library' => self::LIB_LUCIDE, 'style' => '', 'name' => $name]
                : null;
        }

        // Brand-uploaded icon — "custom:slug"
        if (str_starts_with($value, 'custom:')) {
            $slug = substr($value, 7);
            return preg_match(self::CUSTOM_SLUG_RE, $slug)
                ? ['library' => self::LIB_CUSTOM, 'style' => '', 'name' => $slug]
                : null;
        }

        // Reject any other "prefix:" — never silently mis-render an unknown
        // format as a bare Lucide name.
        if (str_contains($value, ':')) {
            return null;
        }

        // Bare name — legacy Lucide.
        return preg_match(self::NAME_RE, $value)
            ? ['library' => self::LIB_LUCIDE, 'style' => '', 'name' => $value]
            : null;
    }

    /** True when $value is a renderable icon. */
    public static function isValid(string $value): bool
    {
        return self::parse($value) !== null;
    }

    /**
     * Canonical, safe-to-store form of a raw value. Returns '' when invalid so
     * callers can persist an empty icon rather than garbage. Bare legacy names
     * are upgraded to the explicit "lucide:" form on the way through.
     */
    public static function sanitize(string $value): string
    {
        $p = self::parse($value);
        if ($p === null) {
            return '';
        }
        return match ($p['library']) {
            self::LIB_FA     => "fa:{$p['style']}:{$p['name']}",
            self::LIB_CUSTOM => "custom:{$p['name']}",
            default          => "lucide:{$p['name']}",
        };
    }

    /**
     * Render an icon value to an <i> element. Returns '' for empty/invalid
     * input. Font Awesome renders immediately via CSS; Lucide emits a
     * data-lucide placeholder that lucide.createIcons() upgrades client-side.
     *
     * @param array<string,string> $attrs Extra attributes; `class` is merged.
     */
    public static function render(string $value, array $attrs = []): string
    {
        $p = self::parse($value);
        if ($p === null) {
            return '';
        }

        $extraClass = trim((string) ($attrs['class'] ?? ''));
        unset($attrs['class']);

        if ($p['library'] === self::LIB_FA) {
            $classes = "fa-{$p['style']} fa-{$p['name']}";
            if ($extraClass !== '') {
                $classes .= ' ' . $extraClass;
            }
            $attrs['class'] = $classes;
            // Icons are decorative unless the caller gave them a label.
            if (!isset($attrs['aria-hidden']) && !isset($attrs['aria-label'])) {
                $attrs['aria-hidden'] = 'true';
            }
            return '<i' . self::attrs($attrs) . '></i>';
        }

        if ($p['library'] === self::LIB_CUSTOM) {
            return self::renderCustom($p['name'], $extraClass, $attrs);
        }

        // Lucide
        $attrs['data-lucide'] = $p['name'];
        if ($extraClass !== '') {
            $attrs['class'] = $extraClass;
        }
        return '<i' . self::attrs($attrs) . '></i>';
    }

    /**
     * Render a brand-uploaded icon. Reads the manifest produced by
     * CustomIconModel::regenerateManifest() (file-cache, no APCu in this
     * stack) and returns either an inline <svg> (theme-able via currentColor)
     * or a raster <img> (color of accent is intentionally not applied — the
     * UI warns the editor when they upload PNG/WebP).
     */
    private static function renderCustom(string $slug, string $extraClass, array $attrs): string
    {
        $manifest = self::customManifest();
        $entry = $manifest[$slug] ?? null;
        if ($entry === null) {
            return '';
        }

        if (($entry['mime'] ?? '') === 'image/svg+xml') {
            $markup = (string) ($entry['markup'] ?? '');
            if ($markup === '') return '';
            return self::injectSvgAttrs($markup, $extraClass, $attrs);
        }

        // Raster: <img>. No currentColor — by design.
        $url = (string) ($entry['url'] ?? '');
        if ($url === '') return '';
        $src = str_starts_with($url, 'http') ? $url : URLROOT . $url;

        $imgAttrs = $attrs;
        if ($extraClass !== '') $imgAttrs['class'] = $extraClass;
        if (!isset($imgAttrs['width'])  && !empty($entry['w'])) $imgAttrs['width']  = (string) $entry['w'];
        if (!isset($imgAttrs['height']) && !empty($entry['h'])) $imgAttrs['height'] = (string) $entry['h'];
        if (!isset($imgAttrs['aria-hidden']) && !isset($imgAttrs['aria-label'])) {
            $imgAttrs['aria-hidden'] = 'true';
        }
        unset($imgAttrs['data-lucide']);

        return '<img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '"'
             . ' alt=""' . self::imgAttrs($imgAttrs) . '>';
    }

    /**
     * Inject class/style/width/height onto the root <svg> of a sanitized
     * markup string. Uses DOMDocument (not regex) because we already trust
     * the bytes — they passed through SvgSanitizer on upload.
     */
    private static function injectSvgAttrs(string $svg, string $extraClass, array $attrs): string
    {
        $doc = new \DOMDocument();
        // The manifest stores XML fragments without declaration; loadXML is fine.
        if (!@$doc->loadXML($svg, LIBXML_NONET)) {
            return ''; // corrupt manifest entry — fail closed
        }
        $root = $doc->documentElement;
        if (!$root) return '';

        if ($extraClass !== '') {
            $existing = trim((string) $root->getAttribute('class'));
            $root->setAttribute('class', $existing === '' ? $extraClass : $existing . ' ' . $extraClass);
        }
        foreach (['width', 'height', 'style', 'id', 'title', 'aria-hidden', 'aria-label', 'role'] as $k) {
            if (isset($attrs[$k])) {
                $root->setAttribute($k, (string) $attrs[$k]);
            }
        }
        if (!$root->hasAttribute('aria-hidden') && !$root->hasAttribute('aria-label')) {
            $root->setAttribute('aria-hidden', 'true');
        }
        $out = $doc->saveXML($root);
        return is_string($out) ? trim($out) : '';
    }

    /** Build escaped attrs for <img>; broader allowlist than the <i> path. */
    private static function imgAttrs(array $attrs): string
    {
        $out = '';
        $allow = ['class','style','id','title','width','height','aria-hidden','aria-label','role','loading'];
        foreach ($attrs as $k => $v) {
            $k = strtolower((string) $k);
            if (!in_array($k, $allow, true)) continue;
            $out .= ' ' . $k . '="' . htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8') . '"';
        }
        return $out;
    }

    /**
     * Read storage/cache/icn-custom-manifest.json once per request.
     * Missing file → empty map (custom: rendering becomes a no-op, never throws).
     */
    private static function customManifest(): array
    {
        if (self::$customManifest !== null) {
            return self::$customManifest;
        }
        $path = __DIR__ . '/../../storage/cache/icn-custom-manifest.json';
        if (!is_file($path)) {
            return self::$customManifest = [];
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return self::$customManifest = [];
        }
        $data = json_decode($raw, true);
        return self::$customManifest = is_array($data) ? ($data['icons'] ?? []) : [];
    }

    /** Test seam: force-reload the manifest from disk on next call. */
    public static function resetManifestCache(): void
    {
        self::$customManifest = null;
    }

    /** Build an escaped attribute string; keys outside the allowlist are dropped. */
    private static function attrs(array $attrs): string
    {
        $out = '';
        foreach ($attrs as $k => $v) {
            $k = strtolower((string) $k);
            if (!in_array($k, self::ALLOWED_ATTRS, true)) {
                continue;
            }
            $out .= ' ' . $k . '="' . htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8') . '"';
        }
        return $out;
    }

    /** Absolute path to the generated icon catalog. */
    public static function catalogPath(): string
    {
        return __DIR__ . '/icon-catalog.json';
    }

    /**
     * Decoded icon catalog (icon-catalog.json) used by the bank + picker.
     * Returns an empty skeleton when the file is missing or corrupt.
     */
    public static function catalog(): array
    {
        $empty = ['version' => '', 'generated' => '', 'count' => 0, 'categories' => [], 'icons' => []];
        $file = self::catalogPath();
        if (!is_file($file)) {
            return $empty;
        }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : $empty;
    }
}
