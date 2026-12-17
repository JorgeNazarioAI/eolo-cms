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

use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Twig bootstrap.
 *
 *   - Templates live in app/Views (same directory as legacy *.view.php).
 *   - Compiled cache → storage/cache/twig (disabled when APP_DEBUG).
 *   - Auto-escape is ON by default for the 'html' strategy, so every {{ var }}
 *     is HTML-encoded unless you mark it with |raw.
 *
 * Globals injected into every template:
 *   - URLROOT, SITENAME, CMS_VERSION       (PHP constants)
 *   - app.user                              (current_user from session)
 *   - app.csp_nonce                         (per-request CSP nonce)
 *   - app.flash                             (one-shot session flash payload)
 *
 * Functions available in templates:
 *   - url('admin/pages')         → "{URLROOT}/admin/pages"
 *   - asset('css/style.css')     → "{URLROOT}/css/style.css"
 *   - csrf_field()               → raw <input type="hidden" name="csrf_token" …>
 *   - csrf_token()               → just the token value
 *   - csp_nonce()                → per-request nonce string
 *   - t('clave')                 → translation via LanguageService
 *   - icon('fa:solid:house')     → raw <i> markup (library-agnostic, see IconService)
 *
 * Filters:
 *   - |sanitize_html             → HTMLPurifier-cleaned HTML (safe to use |raw)
 *   - |nl2br_safe                → escape plain text, then turn newlines into <br>
 */
class TwigService
{
    private static ?Environment $env = null;

    public static function env(): Environment
    {
        if (self::$env !== null) {
            return self::$env;
        }

        $loader = new FilesystemLoader(APPROOT . '/app/Views');

        $cachePath = (defined('EOLO_RUNTIME_STORAGE') ? EOLO_RUNTIME_STORAGE : APPROOT . '/storage') . '/cache/twig';
        if (!is_dir($cachePath)) {
            @mkdir($cachePath, 0755, true);
        }

        $debug = defined('APP_DEBUG') && APP_DEBUG;

        $env = new Environment($loader, [
            'cache'            => $debug ? false : $cachePath,
            // auto_reload must stay on even in production: Twig still uses
            // the compiled cache, but rechecks the source mtime on every
            // render so template edits never get pinned to a stale build.
            // Cost is one stat() per template — negligible.
            'auto_reload'      => true,
            'debug'            => $debug,
            'strict_variables' => false, // CMS-friendly: missing settings shouldn't 500
            'autoescape'       => 'html',
            'charset'          => 'UTF-8',
        ]);

        self::registerGlobals($env);
        self::registerFunctions($env);
        self::registerFilters($env);

        return self::$env = $env;
    }

    private static function registerGlobals(Environment $env): void
    {
        // Static globals — these never change at runtime.
        $env->addGlobal('URLROOT',     defined('URLROOT')     ? URLROOT     : '');
        $env->addGlobal('SITENAME',    defined('SITENAME')    ? SITENAME    : 'Eolo');
        $env->addGlobal('CMS_VERSION', CmsVersion::installed());
        $env->addFunction(new TwigFunction('section_templates', SectionSchema::publicTemplates(...)));
        $env->addFunction(new TwigFunction('section_editor_templates', SectionSchema::editorTemplates(...)));
        $env->addFunction(new TwigFunction('responsive_design_fields', ResponsiveDesign::fields(...)));
        $env->addFunction(new TwigFunction('section_resources', SectionSchema::pageResources(...)));

        // Dynamic `app.*` global — re-evaluated on every render so $_GET,
        // session changes and flash payloads are picked up live.
        $env->addExtension(new AppGlobalsExtension());
    }

    private static function registerFunctions(Environment $env): void
    {
        $env->addFunction(new TwigFunction('url', function (string $path = ''): string {
            $base = defined('URLROOT') ? URLROOT : '';
            if ($path === '') return $base;
            return $base . '/' . ltrim($path, '/');
        }));

        $env->addFunction(new TwigFunction('asset', function (string $path): string {
            $base = defined('URLROOT') ? URLROOT : '';
            $rel  = ltrim($path, '/');
            // Cache-bust only versioned static assets (CSS/JS). User uploads
            // (/uploads/…) already have unique filenames, so adding ?v=mtime
            // there would only churn the browser cache for no gain.
            $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
            $isStatic = in_array($ext, ['css', 'js'], true);
            if ($isStatic) {
                $root = defined('PUBLICROOT') ? PUBLICROOT : APPROOT;
                $ver = @filemtime($root . '/' . $rel);
                if ($ver === false && $root !== APPROOT) {
                    $ver = @filemtime(APPROOT . '/' . $rel);
                }
                if ($ver !== false) {
                    return $base . '/' . $rel . '?v=' . $ver;
                }
            }
            return $base . '/' . $rel;
        }));

        // csrf_field returns raw HTML — mark it safe so {{ csrf_field() }} works.
        $env->addFunction(new TwigFunction('csrf_field', function (): string {
            return csrf_field();
        }, ['is_safe' => ['html']]));

        $env->addFunction(new TwigFunction('csrf_token', function (): string {
            return csrf_token();
        }));

        $env->addFunction(new TwigFunction('csp_nonce', function (): string {
            return csp_nonce();
        }));

        $env->addFunction(new TwigFunction('t', function (string $key): string {
            return LanguageService::translate($key);
        }));

        // icon('fa:solid:house') / icon('box') → <i> markup. Library-agnostic;
        // see IconService. Output is built + escaped there, so mark it safe.
        $env->addFunction(new TwigFunction('icon', function (?string $value, array $attrs = []): string {
            return IconService::render((string) $value, $attrs);
        }, ['is_safe' => ['html']]));
    }

    private static function registerFilters(Environment $env): void
    {
        $env->addFilter(new TwigFilter('sanitize_html', function (?string $html): string {
            if ($html === null || $html === '') return '';
            return HtmlSanitizer::clean($html);
        }, ['is_safe' => ['html']]));

        $env->addFilter(new TwigFilter('nl2br_safe', function (?string $text): string {
            return nl2br(e($text), false);
        }, ['is_safe' => ['html']]));

        // Rich fields opt in with an explicit format marker. Legacy text keeps
        // its escaped line-break rendering until an editor change is saved.
        $env->addFilter(new TwigFilter('rich_text', function (?string $text, ?string $format = null): string {
            if ($format === 'html') {
                return HtmlSanitizer::clean((string) $text);
            }
            return nl2br(e($text ?? ''), false);
        }, ['is_safe' => ['html']]));

        // json_decode — symmetrical to Twig's built-in json_encode. Used by
        // the form builder (custom_form_fields.options_json) and any other
        // place that needs to iterate a stored JSON array inside a template.
        // Returns [] on null/empty/invalid input so {% for %} stays safe.
        $env->addFilter(new TwigFilter('json_decode', function ($raw) {
            if (!is_string($raw) || $raw === '') return [];
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : [];
        }));
    }
}
