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
 * On-demand SEO analyzer.
 *
 * Pure logic: given an entity's resolved SEO fields + (optionally) its content,
 * it returns a 0-100 score and a prioritized list of checks. NEVER call this on
 * a public page render — it's an admin-time tool (dashboard / editor button).
 *
 * Two content shapes are supported, reflecting how this CMS stores content:
 *   - 'content_html'  → blog posts (a single HTML body). Parsed for H1, images,
 *                        links and word count.
 *   - 'content_text'  → CMS pages (assembled from section content_json, which
 *                        has no reliable single HTML body). Only word count and
 *                        keyword-in-content are evaluated; structural checks
 *                        (H1/images/links) are marked not-applicable.
 *
 * Each check carries a severity (critical|high|medium|low|good) and a weight.
 * The score is weight-of-passing / weight-of-applicable, so checks that don't
 * apply (no focus keyword, no content) never penalize the score.
 */
class SeoAnalyzer
{
    public const SEVERITY = ['critical', 'high', 'medium', 'low'];

    /**
     * @param array<string,mixed> $in keys: title, meta_description, slug,
     *        focus_keyword, content_html|content_text, canonical (bool),
     *        robots_index (0/1)
     * @return array{score:int,band:string,checks:array<int,array<string,mixed>>,counts:array<string,int>}
     */
    public function analyze(array $in): array
    {
        $title   = trim((string) ($in['title'] ?? ''));
        $desc    = trim((string) ($in['meta_description'] ?? ''));
        $slug    = trim((string) ($in['slug'] ?? ''));
        $kw      = mb_strtolower(trim((string) ($in['focus_keyword'] ?? '')));
        $canon   = !empty($in['canonical']);
        $indexed = (int) ($in['robots_index'] ?? 1) === 1;

        $html = (string) ($in['content_html'] ?? '');
        $hasHtml = $html !== '';
        $templateH1 = trim((string) ($in['template_h1'] ?? ''));
        $parsed = $hasHtml ? $this->parseHtml($html) : ($templateH1 !== '' ? $this->parseHtml('') : null);
        if ($parsed !== null && $templateH1 !== '') {
            $parsed['h1_count']++;
            $parsed['h1_text'] = $templateH1;
            array_unshift($parsed['heading_levels'], 1);
        }
        $hasStructure = $parsed !== null;
        $contentText = $hasHtml
            ? ($parsed['text'] ?? '')
            : (string) ($in['content_text'] ?? '');
        $wordCount = $this->wordCount($contentText);

        $checks = [];
        $add = function (string $id, string $label, bool $ok, string $sev, string $msg, float $weight) use (&$checks) {
            $checks[] = [
                'id' => $id, 'label' => $label,
                'status' => $ok ? 'good' : $sev,
                'severity' => $ok ? 'good' : $sev,
                'message' => $msg, 'weight' => $weight,
            ];
        };

        // ── Title ────────────────────────────────────────────────────────
        $titleLen = mb_strlen($title);
        $add('title', 'Título SEO', $title !== '' && $titleLen >= 30 && $titleLen <= 60, 'high',
            $title === '' ? 'Falta el título SEO.'
            : ($titleLen < 30 ? "El título es corto ($titleLen). Apunta a 30–60 caracteres."
            : ($titleLen > 60 ? "El título es largo ($titleLen). Google lo recorta sobre los 60." : 'Longitud óptima.')),
            15);

        // ── Meta description ─────────────────────────────────────────────
        $descLen = mb_strlen($desc);
        $add('desc', 'Meta descripción', $desc !== '' && $descLen >= 120 && $descLen <= 160, 'high',
            $desc === '' ? 'Falta la meta descripción.'
            : ($descLen < 120 ? "La descripción es corta ($descLen). Apunta a 120–160."
            : ($descLen > 160 ? "La descripción es larga ($descLen). Se recorta sobre los 160." : 'Longitud óptima.')),
            15);

        // ── Slug ─────────────────────────────────────────────────────────
        $slugClean = $slug !== '' && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug);
        $slugShort = $slug !== '' && mb_strlen($slug) <= 75;
        $add('slug', 'URL / slug', (bool) $slugClean && $slugShort, 'medium',
            !$slugClean ? 'El slug debería ser minúsculas y guiones, sin caracteres especiales.'
            : (!$slugShort ? 'El slug es demasiado largo (>75). Acórtalo.' : 'Slug limpio.'),
            8);

        // ── Canonical / indexing ─────────────────────────────────────────
        $add('canonical', 'Canonical', $canon, 'low',
            $canon ? 'Canonical definido.' : 'Sin canonical propio; se usa la URL de la página (suele bastar).',
            3);
        $add('indexable', 'Indexable', $indexed, 'critical',
            $indexed ? 'La página es indexable.' : 'La página está marcada como noindex: Google no la mostrará.',
            10);

        // ── Focus keyword family (only if a keyword is set) ──────────────
        if ($kw !== '') {
            $inText = $contentText !== '' && mb_strpos(mb_strtolower($contentText), $kw) !== false;
            $add('kw_title', 'Palabra clave en el título', mb_strpos(mb_strtolower($title), $kw) !== false, 'high',
                'La palabra clave principal debería aparecer en el título.', 10);
            $add('kw_desc', 'Palabra clave en la descripción', mb_strpos(mb_strtolower($desc), $kw) !== false, 'medium',
                'Incluye la palabra clave en la meta descripción.', 7);
            $add('kw_url', 'Palabra clave en la URL', mb_strpos($slug, $this->slugify($kw)) !== false, 'medium',
                'La palabra clave debería formar parte del slug.', 6);
            if ($contentText !== '') {
                $add('kw_body', 'Palabra clave en el contenido', $inText, 'medium',
                    'La palabra clave no aparece en el contenido.', 6);
                
                // Keyword density
                $kwCount = mb_substr_count(mb_strtolower($contentText), $kw);
                $density = $wordCount > 0 ? ($kwCount / $wordCount) * 100 : 0;
                $densityOk = ($density >= 0.5 && $density <= 3.0);
                $densitySev = $density > 3.0 ? 'high' : 'medium';
                $densityMsg = sprintf('Densidad de palabra clave: %.2f%%. ', $density);
                if ($density === 0.0) {
                    $densityMsg .= 'La palabra clave no se encontró en el texto.';
                } elseif ($density < 0.5) {
                    $densityMsg .= 'Es demasiado baja (<0.5%). Intenta usarla más veces.';
                } elseif ($density > 3.0) {
                    $densityMsg .= 'Es demasiado alta (>3%). Evita el keyword stuffing.';
                } else {
                    $densityMsg .= 'Densidad óptima (entre 0.5% y 3%).';
                }
                $add('kw_density', 'Densidad de palabra clave', $densityOk, $densitySev, $densityMsg, 6);

                // Keyword in the first 10% of content
                $first10PercentLen = (int) round(mb_strlen($contentText) * 0.10);
                if ($first10PercentLen < 150) $first10PercentLen = min(150, mb_strlen($contentText));
                $first10Text = mb_substr($contentText, 0, $first10PercentLen);
                $inFirst10 = mb_strpos(mb_strtolower($first10Text), $kw) !== false;
                $add('kw_first_10', 'Palabra clave al inicio', $inFirst10, 'medium',
                    $inFirst10 ? 'La palabra clave aparece en el primer 10% del texto.' : 'Intenta introducir la palabra clave al inicio del texto.', 5);
            }
            if ($hasStructure) {
                $add('kw_h1', 'Palabra clave en el H1', mb_strpos(mb_strtolower($parsed['h1_text']), $kw) !== false, 'medium',
                    'Incluye la palabra clave en el encabezado H1.', 6);

                // Keyword in subheadings H2/H3
                $kwInSubheading = false;
                foreach ($parsed['subheadings'] ?? [] as $subText) {
                    if (mb_strpos(mb_strtolower($subText), $kw) !== false) {
                        $kwInSubheading = true;
                        break;
                    }
                }
                $add('kw_subheading', 'Palabra clave en subtítulos (H2/H3)', $kwInSubheading, 'low',
                    $kwInSubheading ? 'La palabra clave aparece en tus subtítulos.' : 'Intenta incluir la palabra clave en al menos un subtítulo (H2/H3).', 5);

                // Keyword in image ALT text
                $informativeAlts = $parsed['img_alts'] ?? [];
                if ($informativeAlts !== []) {
                    $kwInAlt = false;
                    foreach ($informativeAlts as $alt) {
                        if (mb_strpos($alt, $kw) !== false) {
                            $kwInAlt = true;
                            break;
                        }
                    }
                    $add('kw_img_alt', 'Palabra clave en ALT de imágenes', $kwInAlt, 'low',
                        $kwInAlt ? 'La palabra clave aparece en el texto ALT de al menos una imagen.' : 'Añade la palabra clave en el texto ALT de alguna imagen.', 5);
                }
            }
        } else {
            $add('kw_set', 'Palabra clave principal', false, 'low',
                'Define una palabra clave principal para guiar la optimización.', 4);
        }

        // ── Content structure (HTML bodies only) ─────────────────────────
        if ($hasStructure) {
            $add('h1', 'Encabezado H1 único', $parsed['h1_count'] === 1, 'high',
                $parsed['h1_count'] === 0 ? 'No hay un H1. Añade un encabezado principal.'
                : ($parsed['h1_count'] > 1 ? "Hay {$parsed['h1_count']} H1; debería haber solo uno." : 'H1 único.'),
                8);
            
            $add('headings', 'Subtítulos (H2/H3)', $parsed['subheading_count'] > 0, 'low',
                'Usa subtítulos H2/H3 para estructurar el contenido.', 4);

            $headingHierarchyOk = true;
            $previousLevel = 1;
            foreach ($parsed['heading_levels'] as $level) {
                if ($level > $previousLevel + 1) {
                    $headingHierarchyOk = false;
                    break;
                }
                $previousLevel = $level;
            }
            $add('heading_hierarchy', 'Jerarquía de encabezados', $headingHierarchyOk, 'low',
                $headingHierarchyOk
                    ? 'La jerarquía de H1, H2 y H3 no salta niveles.'
                    : 'Hay un salto de nivel en los encabezados. Usa H2 antes de H3 para mantener la estructura.',
                3);

            // Wall of text
            $wallOfText = ($wordCount > 400 && $parsed['subheading_count'] === 0);
            $add('readability_headings', 'Estructura / Pared de texto', !$wallOfText, 'low',
                $wallOfText ? 'Pared de texto detectada: texto largo sin subtítulos H2/H3 para estructurarlo.' : 'Estructura de texto adecuada.', 4);

            // Paragraph length
            $longParagraphs = 0;
            foreach ($parsed['paragraph_word_counts'] ?? [] as $count) {
                if ($count > 150) $longParagraphs++;
            }
            $tooManyLongParagraphs = $longParagraphs > 0;
            $add('readability_paragraphs', 'Longitud de párrafos', !$tooManyLongParagraphs, 'medium',
                $tooManyLongParagraphs
                    ? "Tienes $longParagraphs párrafo(s) demasiado largo(s) (>150 palabras). Divídelos."
                    : 'La longitud de los párrafos es correcta.',
                5);

            if ($parsed['img_total'] > 0) {
                $add('img_alt', 'Imágenes con ALT', $parsed['img_missing_alt'] === 0, 'medium',
                    $parsed['img_missing_alt'] === 0
                        ? 'Todas las imágenes tienen texto ALT.'
                        : "{$parsed['img_missing_alt']} de {$parsed['img_total']} imágenes no tienen atributo ALT.",
                    7);
                
                // Image dimensions (CLS)
                $add('img_dimensions', 'Dimensiones de imagen (CLS)', $parsed['img_missing_dimensions'] === 0, 'low',
                    $parsed['img_missing_dimensions'] > 0
                        ? "{$parsed['img_missing_dimensions']} imágenes no especifican 'width' y 'height'. Esto causa cambios de diseño (CLS)."
                        : 'Todas las imágenes tienen dimensiones especificadas.',
                    4);
            }

            // DOM elements count
            $domSizeOk = $parsed['dom_elements_count'] <= 150;
            $add('dom_size', 'Tamaño del DOM estimado', $domSizeOk, 'low',
                !$domSizeOk
                    ? "El DOM estimado es muy grande ({$parsed['dom_elements_count']} etiquetas). Intenta simplificar el marcado HTML."
                    : "Tamaño del DOM óptimo ({$parsed['dom_elements_count']} etiquetas).",
                3);

            $add('links', 'Enlaces internos', $parsed['internal_links'] > 0, 'medium',
                'La página no tiene enlaces internos hacia otras secciones.', 5);
            
            // External links
            $add('links_external', 'Enlaces externos', $parsed['external_links'] > 0, 'low',
                $parsed['external_links'] > 0 ? 'La página contiene enlaces externos.' : 'Añade algún enlace externo relevante para dar contexto.', 4);
        }

        // ── Word count (any content) ─────────────────────────────────────
        if ($contentText !== '') {
            $add('words', 'Cantidad de contenido', $wordCount >= 300, 'medium',
                $wordCount < 300 ? "Contenido escaso ($wordCount palabras). Apunta a 300+." : "$wordCount palabras.",
                8);
        }

        // ── Score ────────────────────────────────────────────────────────
        $total = 0.0; $earned = 0.0;
        foreach ($checks as $c) {
            $total += $c['weight'];
            if ($c['status'] === 'good') $earned += $c['weight'];
        }
        $score = $total > 0 ? (int) round($earned / $total * 100) : 0;

        // Order failing checks by severity for the recommendations list.
        $rank = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3, 'good' => 9];
        usort($checks, fn ($a, $b) => $rank[$a['severity']] <=> $rank[$b['severity']]);

        if (LanguageService::getCurrentLang() !== 'es') {
            foreach ($checks as &$check) {
                $prefix = 'seo_check_' . $check['id'];
                $labelKey = $prefix . '_label';
                $messageKey = $prefix . ($check['status'] === 'good' ? '_good' : '_issue');
                $label = LanguageService::translate($labelKey);
                $message = LanguageService::translate($messageKey);
                if ($label !== $labelKey) $check['label'] = $label;
                if ($message !== $messageKey) $check['message'] = $message;
            }
            unset($check);
        }

        $counts = ['good' => 0, 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
        foreach ($checks as $c) $counts[$c['severity']]++;

        return ['score' => $score, 'band' => $this->band($score), 'checks' => $checks, 'counts' => $counts];
    }

    /** Map a score to its qualitative band. */
    public function band(int $score): string
    {
        return match (true) {
            $score >= 85 => 'excelente',
            $score >= 70 => 'bueno',
            $score >= 50 => 'mejorable',
            default      => 'deficiente',
        };
    }

    /** Convert arbitrary text to a kebab-case slug (also used by the JS side). */
    public function slugify(string $text): string
    {
        // Deterministic transliteration of the accents that actually occur in
        // Spanish content — iconv //TRANSLIT is locale-dependent and unreliable.
        $map = [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n', 'ç' => 'c',
        ];
        $text = mb_strtolower(trim($text));
        $text = strtr($text, $map);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        return trim($text, '-');
    }

    private function wordCount(string $text): int
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? '');
        if ($text === '') return 0;
        return count(preg_split('/\s+/u', $text) ?: []);
    }

    /**
     * Extract SEO-relevant structure from an HTML body.
     *
     * @return array{text:string,h1_count:int,h1_text:string,subheading_count:int,img_total:int,img_missing_alt:int,internal_links:int,external_links:int,subheadings:array<int,string>,img_alts:array<int,string>,paragraph_word_counts:array<int,int>,dom_elements_count:int,img_missing_dimensions:int}
     */
    private function parseHtml(string $html): array
    {
        $res = [
            'text' => '', 'h1_count' => 0, 'h1_text' => '', 'subheading_count' => 0,
            'img_total' => 0, 'img_missing_alt' => 0, 'internal_links' => 0, 'external_links' => 0,
            'subheadings' => [], 'img_alts' => [], 'paragraph_word_counts' => [],
            'heading_levels' => [], 'dom_elements_count' => 0, 'img_missing_dimensions' => 0,
        ];

        $res['text'] = trim(preg_replace('/\s+/u', ' ', strip_tags($html)) ?? '');

        $prev = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        // Force UTF-8 and wrap so a fragment parses cleanly.
        $dom->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>');
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $h1s = $dom->getElementsByTagName('h1');
        $res['h1_count'] = $h1s->length;
        if ($h1s->length > 0) $res['h1_text'] = trim($h1s->item(0)->textContent ?? '');

        $subheadings = [];
        foreach (['h2', 'h3'] as $h) {
            foreach ($dom->getElementsByTagName($h) as $el) {
                $subheadings[] = trim($el->textContent ?? '');
            }
        }
        $res['subheading_count'] = count($subheadings);
        $res['subheadings'] = $subheadings;
        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//h1 | //h2 | //h3') ?: [] as $heading) {
            $res['heading_levels'][] = (int) substr(strtolower($heading->nodeName), 1);
        }

        foreach ($dom->getElementsByTagName('img') as $img) {
            $res['img_total']++;
            $alt = trim($img->getAttribute('alt'));
            // An explicit empty alt is the standard way to mark a decorative
            // image. Only a missing alt attribute needs editorial attention.
            if (!$img->hasAttribute('alt')) {
                $res['img_missing_alt']++;
            } elseif ($alt !== '') {
                $res['img_alts'][] = mb_strtolower($alt);
            }
            
            $w = $img->getAttribute('width');
            $h = $img->getAttribute('height');
            if (empty($w) || empty($h)) {
                $res['img_missing_dimensions']++;
            }
        }

        foreach ($dom->getElementsByTagName('a') as $a) {
            $href = trim($a->getAttribute('href'));
            if ($href === '' || str_starts_with($href, '#')) continue;
            $isExternal = (bool) preg_match('#^https?://#i', $href)
                && !str_contains($href, parse_url(URLROOT, PHP_URL_HOST) ?: '###');
            if ($isExternal) $res['external_links']++;
            else $res['internal_links']++;
        }

        $pWordCounts = [];
        foreach ($dom->getElementsByTagName('p') as $p) {
            $pText = trim($p->textContent ?? '');
            if ($pText !== '') {
                $pWordCounts[] = $this->wordCount($pText);
            }
        }
        $res['paragraph_word_counts'] = $pWordCounts;

        $res['dom_elements_count'] = max(0, $dom->getElementsByTagName('*')->length - 1);

        return $res;
    }
}
