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
namespace App\Controllers\Admin;

use App\Core\SeoAnalyzer;
use App\Models\BlogModel;
use App\Models\PageModel;
use App\Models\SeoMetaModel;

/**
 * SEO dashboard — admin-only overview of the site's on-page SEO health.
 *
 * Runs SeoAnalyzer over every published page and post on demand, aggregates the
 * results (score bands + common gaps) and lists each item with its score and
 * top recommendation. Analysis is on-demand (this page only) — never on a
 * public render. The computed score is persisted back to seo_meta.score so the
 * editor and future widgets can read it without re-analyzing.
 */
class SeoController extends BaseAdminController
{
    private PageModel $pages;
    private BlogModel $posts;
    private SeoMetaModel $seo;
    private SeoAnalyzer $analyzer;
    private \App\Core\PageSeoRenderer $pageRenderer;

    public function __construct()
    {
        parent::__construct();
        // EDITOR level so content creators can call analyzeAjax() from the
        // SEO panel.  The dashboard index() adds its own CLIENT_ADMIN guard.
        $this->requireRole('EDITOR');
        $this->pages        = new PageModel();
        $this->posts        = new BlogModel();
        $this->seo          = new SeoMetaModel();
        $this->analyzer     = new SeoAnalyzer();
        $this->pageRenderer = new \App\Core\PageSeoRenderer($this->pages);
    }

    public function index(): void
    {
        if ((new \App\Models\AppModel())->isActive('eolo-seo')) {
            header('Location: ' . URLROOT . '/admin/apps/eolo-seo?tab=dashboard');
            exit;
        }

        // Full dashboard is admin-only; editors only reach analyzeAjax().
        $this->requireRole('CLIENT_ADMIN');
        $items = array_merge($this->analyzePages(), $this->analyzePosts());

        // Aggregate metrics for the dashboard cards.
        $bands = ['excelente' => 0, 'bueno' => 0, 'mejorable' => 0, 'deficiente' => 0];
        $noTitle = 0; $noDesc = 0; $noindex = 0; $scoreSum = 0;
        foreach ($items as $it) {
            $bands[$it['band']]++;
            $scoreSum += $it['score'];
            if ($it['no_title']) $noTitle++;
            if ($it['no_desc'])  $noDesc++;
            if ($it['noindex'])  $noindex++;
        }
        $total = count($items);
        $avg = $total > 0 ? (int) round($scoreSum / $total) : 0;

        // Worst first — that's where attention should go.
        usort($items, fn ($a, $b) => $a['score'] <=> $b['score']);

        $this->twig('admin/seo/dashboard', $this->adminLayoutData([
            'active_key'  => 'seo.dashboard',
            'title'       => 'Centro SEO',
            'seo_items'   => $items,
            'seo_total'   => $total,
            'seo_avg'     => $avg,
            'seo_avg_band'=> $this->analyzer->band($avg),
            'seo_bands'   => $bands,
            'seo_no_title'=> $noTitle,
            'seo_no_desc' => $noDesc,
            'seo_noindex' => $noindex,
            'seo_dup_slugs' => $this->countDuplicateSlugs(),
        ]));
    }

    /** @return array<int,array<string,mixed>> */
    private function analyzePages(): array
    {
        $out = [];
        foreach ($this->pages->getAll() as $p) {
            if (($p->status ?? '') !== 'PUBLISHED') continue;
            $meta  = $this->seo->get('page', (int) $p->id);
            // seo_meta is the source of truth; fall back to the (mirrored) page
            // columns and finally the page title.
            $title = ($meta->meta_title ?? '') ?: ($p->meta_title ?: $p->title);
            $desc  = (string) (($meta->meta_description ?? '') ?: ($p->meta_desc ?? ''));
            // Compile the section HTML so structural checks (H1/ALT/links)
            // run on dynamic pages; fall back to plain text if it can't render.
            $html = $this->pageRenderer->htmlForPage((int) $p->id);
            $analysisInput = [
                'title'            => $title,
                'meta_description' => $desc,
                'slug'             => $p->slug,
                'focus_keyword'    => $meta->focus_keyword ?? '',
                'canonical'        => !empty($meta->canonical_url),
                'robots_index'     => $meta->robots_index ?? 1,
            ];
            if ($html !== '') {
                $analysisInput['content_html'] = $html;
            } else {
                $analysisInput['content_text'] = $this->assemblePageText((int) $p->id);
            }
            $res = $this->analyzer->analyze($analysisInput);
            $this->persistScore('page', (int) $p->id, $res['score']);
            $out[] = $this->row('page', $p->id, $title, $p->slug, URLROOT . '/admin/pages/edit/' . $p->id,
                $res, $title === '', $desc === '', ($meta->robots_index ?? 1) == 0);
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function analyzePosts(): array
    {
        $out = [];
        foreach ($this->posts->getAll(['status' => 'published', 'limit' => 100]) as $p) {
            $meta  = $this->seo->get('post', (int) $p->id);
            $title = $meta->meta_title ?? $p->title;
            $desc  = (string) ($meta->meta_description ?? $p->excerpt ?? '');
            $res = $this->analyzer->analyze([
                'title'            => $title,
                'meta_description' => $desc,
                'slug'             => $p->slug,
                'focus_keyword'    => $meta->focus_keyword ?? '',
                'canonical'        => !empty($meta->canonical_url),
                'robots_index'     => $meta->robots_index ?? 1,
                'content_html'     => (string) ($p->content ?? ''),
            ]);
            $this->persistScore('post', (int) $p->id, $res['score']);
            $out[] = $this->row('post', $p->id, $title, $p->slug, URLROOT . '/admin/blog/edit/' . $p->id,
                $res, ($meta->meta_title ?? '') === '', $desc === '', ($meta->robots_index ?? 1) == 0);
        }
        return $out;
    }

    /** Build the per-row payload the dashboard table consumes. */
    private function row(string $type, $id, string $title, string $slug, string $editUrl, array $res, bool $noTitle, bool $noDesc, bool $noindex): array
    {
        // Top recommendation = highest-severity failing check.
        $top = '';
        foreach ($res['checks'] as $c) {
            if ($c['status'] !== 'good') { $top = $c['message']; break; }
        }
        return [
            'type' => $type, 'id' => (int) $id, 'title' => $title, 'slug' => $slug,
            'edit_url' => $editUrl, 'score' => $res['score'], 'band' => $res['band'],
            'top_issue' => $top, 'no_title' => $noTitle, 'no_desc' => $noDesc, 'noindex' => $noindex,
        ];
    }

    /** Concatenate every string scalar in a page's section content_json. */
    private function assemblePageText(int $pageId): string
    {
        $parts = [];
        foreach ($this->pages->getSections($pageId) ?: [] as $s) {
            $decoded = json_decode((string) ($s->content_json ?? ''), true);
            if (is_array($decoded)) $this->collectStrings($decoded, $parts);
        }
        return trim(implode(' ', $parts));
    }

    /** @param array<mixed> $data @param array<string> $out */
    private function collectStrings(array $data, array &$out): void
    {
        foreach ($data as $v) {
            if (is_string($v)) $out[] = $v;
            elseif (is_array($v)) $this->collectStrings($v, $out);
        }
    }

    private function persistScore(string $type, int $id, int $score): void
    {
        // Lightweight UPDATE — only touches rows that already exist; we don't
        // want to create empty seo_meta rows just to store a score.
        try {
            $db = \App\Core\Database::getInstance();
            $db->query("UPDATE seo_meta SET score = :s WHERE entity_type = :t AND entity_id = :i");
            $db->bind(':s', $score);
            $db->bind(':t', $type);
            $db->bind(':i', $id);
            $db->execute();
        } catch (\Throwable $e) {
            // Score persistence is best-effort; never block the dashboard.
        }
    }

    /** Count slugs that collide within the pages table and within blog_posts. */
    private function countDuplicateSlugs(): int
    {
        $db = \App\Core\Database::getInstance();
        $n = 0;
        foreach (['pages', 'blog_posts'] as $table) {
            try {
                $db->query("SELECT COUNT(*) AS c FROM (
                    SELECT slug FROM {$table} WHERE deleted_at IS NULL GROUP BY slug HAVING COUNT(*) > 1
                ) d");
                $row = $db->single();
                $n += (int) ($row->c ?? 0);
            } catch (\Throwable $e) {
                // table/column may differ on old installs — ignore.
            }
        }
        return $n;
    }

    // ─── AJAX endpoint for the live SEO widget ───────────────────────────

    /**
     * POST admin/seo/analyze — runs SeoAnalyzer on the submitted fields and
     * returns JSON {score, band, checks, counts}. Called by the live SEO
     * widget in _seo_panel.twig via a debounced fetch().
     */
    public function analyzeAjax(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'POST only']);
            exit;
        }

        $data = [
            'title'            => trim((string) ($_POST['title'] ?? '')),
            'meta_description' => trim((string) ($_POST['meta_description'] ?? '')),
            'slug'             => trim((string) ($_POST['slug'] ?? '')),
            'focus_keyword'    => trim((string) ($_POST['focus_keyword'] ?? '')),
            'canonical'        => !empty($_POST['canonical']),
            'robots_index'     => (int) ($_POST['robots_index'] ?? 1),
            'content_html'     => trim((string) ($_POST['content_html'] ?? '')),
            'content_text'     => trim((string) ($_POST['content_text'] ?? '')),
        ];

        // For pages the editor has no content field in the DOM — compile the
        // section HTML server-side so the live widget audits H1/ALT/links too.
        $pageId = (int) ($_POST['page_id'] ?? 0);
        if ($pageId > 0 && $data['content_html'] === '') {
            $data['content_html'] = $this->pageRenderer->htmlForPage($pageId);
        }

        $result = $this->analyzer->analyze($data);

        header('Content-Type: application/json');
        echo json_encode($result);
        exit;
    }

    /**
     * POST admin/seo/suggest-meta — heuristic meta-description generator for
     * pages. Reuses the section text, weaves in the focus keyword and trims to
     * a clean ~155-char snippet. No external/AI calls. Returns {description}.
     */
    public function suggestMeta(): void
    {
        header('Content-Type: application/json');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'POST only']);
            exit;
        }

        $pageId  = (int) ($_POST['page_id'] ?? 0);
        $keyword = trim((string) ($_POST['focus_keyword'] ?? ''));
        $title   = trim((string) ($_POST['title'] ?? ''));

        $text = $pageId > 0 ? $this->assemblePageText($pageId) : '';

        echo json_encode(['description' => $this->buildMetaDescription($text, $keyword, $title)]);
        exit;
    }

    /**
     * Compose a meta description (~155 chars) from page text. Leads with the
     * focus keyword when it isn't already present, then appends as much clean
     * body text as fits without cutting a word mid-way.
     */
    private function buildMetaDescription(string $text, string $keyword, string $title): string
    {
        $max = 155;

        // Normalise whitespace; drop any leftover tags just in case.
        $body = trim(preg_replace('/\s+/', ' ', strip_tags($text)));
        if ($body === '') $body = trim(preg_replace('/\s+/', ' ', strip_tags($title)));
        if ($body === '') return '';

        $keyword = trim(preg_replace('/\s+/', ' ', $keyword));
        $lead = '';
        if ($keyword !== '' && stripos($body, $keyword) === false) {
            // Capitalise the first letter of the keyword for a natural lead-in.
            $lead = mb_strtoupper(mb_substr($keyword, 0, 1)) . mb_substr($keyword, 1) . ': ';
        }

        $candidate = $lead . $body;
        if (mb_strlen($candidate) <= $max) {
            return $candidate;
        }

        // Trim to the last whole word that fits, then tidy trailing punctuation.
        $cut = mb_substr($candidate, 0, $max);
        $lastSpace = mb_strrpos($cut, ' ');
        if ($lastSpace !== false && $lastSpace > 0) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }
        $cut = rtrim($cut, " \t\n\r\0\x0B.,;:-");
        return $cut . '…';
    }
}
