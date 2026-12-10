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

use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Thin wrapper around HTMLPurifier with a CMS-friendly allowlist.
 *
 * Use this for any HTML produced by the WYSIWYG editor before rendering it
 * back to public visitors — i.e. blog posts and rich_content sections.
 * Inputs from EDITOR-or-above are still passed through this filter because
 * "trusted editor" is not the same as "trusted XSS payload".
 */
class HtmlSanitizer
{
    private static ?HTMLPurifier $instance = null;

    public static function clean(string $html): string
    {
        if ($html === '') return '';
        return self::instance()->purify($html);
    }

    private static function instance(): HTMLPurifier
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $config = HTMLPurifier_Config::createDefault();

        // Compiled definition cache lives in storage/, not in vendor/
        $cacheDir = APPROOT . '/storage/cache/htmlpurifier';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        $config->set('Cache.SerializerPath', $cacheDir);

        // Output options. HTMLPurifier 4.x doesn't support an "HTML 5" Doctype
        // directly; the default (HTML 4.01 Transitional) is the safest
        // intersection with HTML5 for our tag whitelist.
        $config->set('Output.Newline', "\n");
        $config->set('AutoFormat.AutoParagraph', false);
        $config->set('AutoFormat.RemoveEmpty', true);

        // Allow a useful but conservative subset of tags/attributes.
        // Only elements/attributes HTMLPurifier actually supports: listing
        // unsupported ones (mark, figure, figcaption, iframe allow*) emitted
        // E_USER_WARNING on the first (uncached) definition build.
        $config->set('HTML.Allowed',
            'p,br,hr,'
          . 'h1,h2,h3,h4,h5,h6,'
          . 'strong,b,em,i,u,s,small,sub,sup,'
          . 'ul,ol,li,'
          . 'blockquote,pre,code,'
          . 'a[href|title|target|rel],'
          . 'img[src|alt|title|width|height],'
          . 'table,thead,tbody,tr,th,td,'
          . 'iframe[src|width|height|frameborder|title],'
          . 'span,div'
        );

        // Force safe link behaviour
        $config->set('HTML.TargetBlank', false); // we add rel ourselves
        $config->set('Attr.AllowedFrameTargets', ['_blank', '_self']);
        $config->set('HTML.Nofollow', true);
        $config->set('Attr.AllowedRel', ['nofollow', 'noopener', 'noreferrer']);

        // Restrict iframe sources to known video providers
        $config->set('URI.SafeIframeRegexp',
            '%^(https?:)?//(www\\.youtube(-nocookie)?\\.com/embed/|player\\.vimeo\\.com/video/)%'
        );
        $config->set('HTML.SafeIframe', true);

        // Disallow inline event handlers and javascript: URIs (default, but explicit)
        $config->set('URI.DisableExternalResources', false);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);

        return self::$instance = new HTMLPurifier($config);
    }
}
