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

namespace App\Core\Sanitizer;

use enshrined\svgSanitize\Sanitizer as EnshrinedSanitizer;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Two-pass SVG sanitizer for the custom icon library.
 *
 * Pass 1 — enshrined/svg-sanitize: drops <script>, on* handlers, dangerous
 *          href values, remote references (`<use href="http://...">`).
 *
 * Pass 2 — our own DOMDocument walk: enforces an explicit element + attribute
 *          allowlist (tighter than upstream defaults), drops embedded
 *          <style>/<foreignObject>/<metadata>, normalizes href to `#fragment`,
 *          and optionally rewrites root fill/stroke to `currentColor` so the
 *          card accent system can theme the icon via CSS.
 *
 * Output: SanitizeResult with the final markup (minified), how many nodes
 * were removed in each pass, and the SVG's declared width/height/viewBox so
 * the upload path can store them in `custom_icons` for UX hints.
 */
final class SvgSanitizer
{
    /**
     * Elements we accept in the output. Anything else gets dropped by post-filter.
     * Kept intentionally short — every entry is a vector primitive or a
     * gradient/clip helper, no text, no embedded HTML.
     */
    private const ALLOWED_TAGS = [
        'svg','g','path','circle','rect','polygon','polyline','line','ellipse',
        'defs','symbol','use','title','desc',
        'linearGradient','radialGradient','stop',
        'clipPath','mask',
    ];

    /** Attributes accepted on the allowed elements. */
    private const ALLOWED_ATTRS = [
        'xmlns','xmlns:xlink','viewBox','width','height',
        'fill','stroke','stroke-width','stroke-linecap','stroke-linejoin',
        'stroke-miterlimit','stroke-dasharray','fill-rule','clip-rule',
        'transform','d','x','y','x1','x2','y1','y2',
        'cx','cy','r','rx','ry','points','offset',
        'stop-color','stop-opacity','opacity',
        'id','class','href','xlink:href',
        'clip-path','mask','gradientUnits','gradientTransform','spreadMethod',
    ];

    /**
     * Hard cap on SVG byte size. 100 KB is generous for any reasonable icon
     * (most are < 5 KB); above that we suspect Illustrator junk or a DoS.
     */
    public const MAX_BYTES = 100 * 1024;

    /**
     * Maximum number of removals before we reject the file entirely.
     * Below this we tolerate the cleanup; at/above we assume the file is
     * crafted and refuse to store it.
     */
    public const REJECT_REMOVALS_AT = 5;

    /**
     * Sanitize raw SVG bytes.
     *
     * @return SanitizeResult Markup is empty + ok=false when rejected.
     */
    public function sanitize(string $rawSvg, bool $applyCurrentColor = true, int $maxBytes = self::MAX_BYTES): SanitizeResult
    {
        $byteLen = strlen($rawSvg);
        if ($byteLen === 0) {
            return SanitizeResult::reject('empty');
        }
        if ($byteLen > $maxBytes) {
            return SanitizeResult::reject('too_large', ['bytes' => $byteLen]);
        }

        // First sniff: must start with `<?xml` or `<svg`. Cheap polyglot defence.
        $head = ltrim($rawSvg);
        if (!str_starts_with($head, '<?xml') && !str_starts_with($head, '<svg')) {
            return SanitizeResult::reject('not_svg');
        }

        // ── Pass 1: enshrined ───────────────────────────────────────────
        $en = new EnshrinedSanitizer();
        $en->minify(true);
        $en->removeRemoteReferences(true);
        $cleaned = $en->sanitize($rawSvg);
        if (!is_string($cleaned) || $cleaned === '') {
            return SanitizeResult::reject('enshrined_rejected');
        }
        $pass1Removed = $en->getXmlIssues() ? count($en->getXmlIssues()) : 0;

        // ── Pass 2: DOMDocument allowlist ───────────────────────────────
        $prevInternal = libxml_use_internal_errors(true);
        $prevEntity = self::disableEntityLoaderLegacy();

        $doc = new DOMDocument();
        // Suppress noisy warnings during loadXML.
        $ok = @$doc->loadXML($cleaned, LIBXML_NONET | LIBXML_NOENT | LIBXML_DTDLOAD | LIBXML_DTDATTR);

        libxml_clear_errors();
        libxml_use_internal_errors($prevInternal);
        self::restoreEntityLoaderLegacy($prevEntity);

        if (!$ok) {
            return SanitizeResult::reject('xml_parse_failed');
        }

        $root = $doc->documentElement;
        if (!$root || strtolower($root->localName ?? '') !== 'svg') {
            return SanitizeResult::reject('root_not_svg');
        }

        $removed = [];
        $this->walkAndPrune($root, $removed);

        if (!empty($removed['critical'])) {
            // Anything in the critical list (script, foreignObject, on* attrs)
            // means the file is hostile — refuse on principle.
            return SanitizeResult::reject('hostile_content', ['removed' => $removed]);
        }

        $totalRemoved = $pass1Removed + ($removed['count'] ?? 0);
        if ($totalRemoved >= self::REJECT_REMOVALS_AT) {
            return SanitizeResult::reject('too_many_removals', [
                'removed_pass1' => $pass1Removed,
                'removed_pass2' => $removed['count'] ?? 0,
            ]);
        }

        // Width/height/viewBox metadata for UX hint.
        $width  = self::dimensionAttr($root, 'width');
        $height = self::dimensionAttr($root, 'height');
        if (($width === null || $height === null) && $root->hasAttribute('viewBox')) {
            // viewBox = "minX minY width height"
            $parts = preg_split('/\s+/', trim($root->getAttribute('viewBox')));
            if ($parts !== false && count($parts) === 4) {
                $width  ??= (int) round((float) $parts[2]);
                $height ??= (int) round((float) $parts[3]);
            }
        }

        // Optional theming: rewrite literal root colors to currentColor so
        // the section's accent CSS variable can re-theme the icon.
        if ($applyCurrentColor) {
            $this->applyCurrentColor($root);
        }

        // Re-serialize. saveXML(documentElement) drops the XML declaration.
        $finalSvg = $doc->saveXML($root);
        if (!is_string($finalSvg) || $finalSvg === '') {
            return SanitizeResult::reject('serialize_failed');
        }

        // saveXML adds a newline + leading whitespace; trim.
        $finalSvg = trim($finalSvg);

        return SanitizeResult::ok($finalSvg, $totalRemoved, $width, $height);
    }

    /** Recursive prune. Mutates $removed counters. */
    private function walkAndPrune(DOMNode $node, array &$removed): void
    {
        $removed['count']    ??= 0;
        $removed['critical'] ??= [];

        // Collect children first because we'll mutate during iteration.
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->localName);

                // Drop element if tag not in allowlist.
                if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                    $node->removeChild($child);
                    $removed['count']++;
                    // Track hostile ones explicitly so the caller can reject.
                    if (in_array($tag, ['script','foreignobject','style','metadata','animatetransform','animate','set'], true)) {
                        $removed['critical'][] = $tag;
                    }
                    continue;
                }

                // Clean attributes
                $attrsToRemove = [];
                foreach ($child->attributes as $attr) {
                    $name = strtolower($attr->name);

                    // on* handlers are always hostile.
                    if (str_starts_with($name, 'on')) {
                        $attrsToRemove[] = $attr->name;
                        $removed['critical'][] = "attr:$name";
                        continue;
                    }

                    // Not in allowlist → drop.
                    if (!in_array($name, self::ALLOWED_ATTRS, true)) {
                        $attrsToRemove[] = $attr->name;
                        $removed['count']++;
                        continue;
                    }

                    // href / xlink:href: only `#fragment` is allowed.
                    if ($name === 'href' || $name === 'xlink:href') {
                        $v = trim((string) $attr->value);
                        if ($v === '' || $v[0] !== '#') {
                            $attrsToRemove[] = $attr->name;
                            $removed['count']++;
                            // If it's clearly a URL scheme attempt, log as critical.
                            if (preg_match('#^(?:https?|javascript|data|file|ftp):#i', $v)) {
                                $removed['critical'][] = "href:scheme";
                            }
                            continue;
                        }
                    }

                    // style attribute is blocked even when present in our list
                    // (we don't allow it). Defensive — keep this case in sync if
                    // ALLOWED_ATTRS changes.
                    if ($name === 'style') {
                        $attrsToRemove[] = $attr->name;
                        $removed['count']++;
                    }
                }
                foreach ($attrsToRemove as $a) {
                    $child->removeAttribute($a);
                }

                // Recurse
                $this->walkAndPrune($child, $removed);
            } elseif ($child->nodeType === XML_COMMENT_NODE) {
                $node->removeChild($child);
                $removed['count']++;
            } elseif ($child->nodeType === XML_PI_NODE) {
                // Processing instructions — drop.
                $node->removeChild($child);
                $removed['count']++;
            }
            // Text nodes inside <title>/<desc> are fine; everything else
            // gets text dropped at saveXML time naturally.
        }
    }

    /**
     * Replace literal fill/stroke values on the root <svg> with `currentColor`
     * so the icon adopts the surrounding text color in CSS.
     */
    private function applyCurrentColor(DOMElement $root): void
    {
        foreach (['fill', 'stroke'] as $attr) {
            if ($root->hasAttribute($attr)) {
                $v = strtolower(trim($root->getAttribute($attr)));
                if ($v === 'none' || $v === 'currentcolor' || $v === '') {
                    continue;
                }
                // Looks like a color literal (named / hex / rgb()) → rewrite.
                if (preg_match('/^(#[0-9a-f]{3,8}|rgb|hsl|black|white|gray|grey)/i', $v)) {
                    $root->setAttribute($attr, 'currentColor');
                }
            }
        }
        // If the root has neither fill nor stroke declared, set fill=currentColor
        // so the icon is theme-able by default.
        if (!$root->hasAttribute('fill') && !$root->hasAttribute('stroke')) {
            $root->setAttribute('fill', 'currentColor');
        }
    }

    /** Read a px dimension from an attribute, ignoring units. */
    private static function dimensionAttr(DOMElement $el, string $name): ?int
    {
        if (!$el->hasAttribute($name)) return null;
        $v = trim($el->getAttribute($name));
        if (preg_match('/^(\d+(?:\.\d+)?)(?:px)?$/i', $v, $m)) {
            return (int) round((float) $m[1]);
        }
        return null;
    }

    /**
     * libxml_disable_entity_loader is deprecated in PHP 8.0+; the default is
     * already true. Kept as a guard for older runtimes.
     */
    private static function disableEntityLoaderLegacy(): ?bool
    {
        if (PHP_VERSION_ID < 80000 && function_exists('libxml_disable_entity_loader')) {
            return @libxml_disable_entity_loader(true);
        }
        return null;
    }

    private static function restoreEntityLoaderLegacy(?bool $prev): void
    {
        if ($prev !== null && PHP_VERSION_ID < 80000 && function_exists('libxml_disable_entity_loader')) {
            @libxml_disable_entity_loader($prev);
        }
    }
}
