<?php
namespace App\Apps\EoloSpeed;

/**
 * Deliberately conservative HTML minifier: it only touches whitespace
 * between tags and strips HTML comments, and never looks inside
 * <script>/<style>/<pre>/<textarea> — collapsing whitespace in a <script>
 * block can silently break `//` line comments or template literals, so
 * those segments are extracted first and spliced back untouched.
 */
final class HtmlMinifier
{
    public static function minify(string $html): string
    {
        $protected = [];
        $placeholder = static function (string $match) use (&$protected): string {
            $key = "\0EOLOSPEED" . count($protected) . "\0";
            $protected[$key] = $match;
            return $key;
        };

        // Pull out script/style/pre/textarea blocks verbatim before touching
        // anything else.
        $html = preg_replace_callback(
            '#<(script|style|pre|textarea)\b[^>]*>.*?</\1>#is',
            fn ($m) => $placeholder($m[0]),
            $html
        ) ?? $html;

        // Strip HTML comments (but keep conditional comments, unused by any
        // supported browser today, and never touch the protected blocks
        // above since they're already swapped out for opaque placeholders).
        $html = preg_replace('/<!--(?!\[if).*?-->/s', '', $html) ?? $html;

        // Collapse runs of whitespace that sit entirely between two tags
        // into a single space, and trim leading/trailing whitespace on each
        // line. Never touches whitespace inside a tag's attributes.
        $html = preg_replace('/>\s{2,}</', '> <', $html) ?? $html;
        $html = preg_replace('/^[ \t]+|[ \t]+$/m', '', $html) ?? $html;
        $html = preg_replace('/\n{2,}/', "\n", $html) ?? $html;

        // Restore the protected blocks.
        return strtr($html, $protected);
    }
}
