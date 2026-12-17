<?php
namespace App\Apps\EoloSeo\Controllers;

use App\Controllers\Admin\BaseAdminController;
use App\Models\BlogModel;
use App\Models\PageModel;
use App\Models\SeoMetaModel;
use App\Core\SeoAnalyzer;
use App\Core\SeoLocal;
use App\Models\SettingsModel;
use App\Models\SeoKeywordModel;
use App\Models\RedirectModel;
use App\Models\Seo404Model;

class SeoAdminController extends BaseAdminController
{
    private PageModel $pages;
    private BlogModel $posts;
    private SeoMetaModel $seo;
    private SeoAnalyzer $analyzer;
    private \App\Core\PageSeoRenderer $pageRenderer;

    public function __construct()
    {
        parent::__construct();
        $this->requireRole('EDITOR'); // Editors can view most tabs; client admins see global/dashboard configs
        $this->pages        = new PageModel();
        $this->posts        = new BlogModel();
        $this->seo          = new SeoMetaModel();
        $this->analyzer     = new SeoAnalyzer();
        $this->pageRenderer = new \App\Core\PageSeoRenderer($this->pages);
    }

    public function index(): void
    {
        $tab = $_GET['tab'] ?? 'dashboard';
        $validTabs = ['dashboard', 'local', 'keywords', 'global', 'redirects', '404'];
        if (!in_array($tab, $validTabs, true)) {
            $tab = 'dashboard';
        }

        $settings = new SettingsModel();
        $log404 = new Seo404Model();
        $pending404 = $log404->countUnresolved();

        $appData = [
            'active_key'         => 'app.eolo-seo',
            'active_tab'         => $tab,
            'pending_404_count'  => $pending404,
            'flash'              => $this->flash(),
        ];

        switch ($tab) {
            case 'dashboard':
                $this->requireRole('CLIENT_ADMIN');
                $items = array_merge($this->analyzePages(), $this->analyzePosts());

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

                usort($items, fn ($a, $b) => $a['score'] <=> $b['score']);

                $appData += [
                    'title'        => \App\Core\LanguageService::translate('seo_app_center'),
                    'seo_items'    => $items,
                    'seo_total'    => $total,
                    'seo_avg'      => $avg,
                    'seo_avg_band' => $this->analyzer->band($avg),
                    'seo_bands'    => $bands,
                    'seo_no_title' => $noTitle,
                    'seo_no_desc'  => $noDesc,
                    'seo_noindex'  => $noindex,
                    'seo_dup_slugs'=> $this->countDuplicateSlugs(),
                ];
                break;

            case 'local':
                $local = SeoLocal::sanitize($settings->get('seo_local'));
                $appData += [
                    'title'          => \App\Core\LanguageService::translate('seo_local_title'),
                    'local'          => $local,
                    'business_types' => SeoLocal::BUSINESS_TYPES,
                ];
                break;

            case 'keywords':
                $keywordModel = new SeoKeywordModel();
                $appData += [
                    'title'           => \App\Core\LanguageService::translate('seo_keywords_title'),
                    'keywords'        => $keywordModel->getAll(),
                    'cannibalization' => $keywordModel->cannibalization(),
                    'intents'         => SeoKeywordModel::INTENTS,
                    'priorities'      => SeoKeywordModel::PRIORITIES,
                ];
                break;

            case 'global':
                $this->requireRole('CLIENT_ADMIN');
                $seo = $settings->get('seo') ?: (object) [
                    'ga4_id'          => '',
                    'pixel_id'        => '',
                    'og_image'        => '',
                    'favicon'         => '',
                    'site_logo_light' => '',
                    'site_logo_dark'  => '',
                ];
                $appData += [
                    'title' => \App\Core\LanguageService::translate('seo_app_global'),
                    'seo'   => $seo,
                ];
                break;

            case 'redirects':
                $redirectModel = new RedirectModel();
                $appData += [
                    'title'     => \App\Core\LanguageService::translate('redirects'),
                    'redirects' => $redirectModel->getAll(),
                ];
                break;

            case '404':
                $appData += [
                    'title' => \App\Core\LanguageService::translate('seo_404_title'),
                    'logs'  => $log404->getAll(true),
                ];
                break;
        }

        // Render the view using the @app_eolo_seo namespace
        echo \App\Core\TwigService::env()->render('@app_eolo_seo/' . $tab . '.twig', $this->adminLayoutData($appData));
    }

    private function analyzePages(): array
    {
        $out = [];
        foreach ($this->pages->getAll() as $p) {
            if (($p->status ?? '') !== 'PUBLISHED') continue;
            $meta  = $this->seo->get('page', (int) $p->id);
            $title = ($meta->meta_title ?? '') ?: ($p->meta_title ?: $p->title);
            $desc  = (string) (($meta->meta_description ?? '') ?: ($p->meta_desc ?? ''));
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
            $out[] = $this->row('page', $p->id, $title, $p->slug,
                $res, $title === '', $desc === '', ($meta->robots_index ?? 1) == 0);
        }
        return $out;
    }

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
            $out[] = $this->row('post', $p->id, $title, $p->slug,
                $res, ($meta->meta_title ?? '') === '', $desc === '', ($meta->robots_index ?? 1) == 0);
        }
        return $out;
    }

    private function row(string $type, $id, string $title, string $slug, array $res, bool $noTitle, bool $noDesc, bool $noindex): array
    {
        $top = '';
        foreach ($res['checks'] as $c) {
            if ($c['status'] !== 'good') { $top = $c['message']; break; }
        }
        return [
            'type' => $type, 'id' => (int) $id, 'title' => $title, 'slug' => $slug,
            'score' => $res['score'], 'band' => $res['band'],
            'top_issue' => $top, 'no_title' => $noTitle, 'no_desc' => $noDesc, 'noindex' => $noindex,
        ];
    }

    private function assemblePageText(int $pageId): string
    {
        $parts = [];
        foreach ($this->pages->getSections($pageId) ?: [] as $s) {
            $decoded = json_decode((string) ($s->content_json ?? ''), true);
            if (is_array($decoded)) $this->collectStrings($decoded, $parts);
        }
        return trim(implode(' ', $parts));
    }

    private function collectStrings(array $data, array &$out): void
    {
        foreach ($data as $v) {
            if (is_string($v)) $out[] = $v;
            elseif (is_array($v)) $this->collectStrings($v, $out);
        }
    }

    private function persistScore(string $type, int $id, int $score): void
    {
        try {
            $db = \App\Core\Database::getInstance();
            $db->query("UPDATE seo_meta SET score = :s WHERE entity_type = :t AND entity_id = :i");
            $db->bind(':s', $score);
            $db->bind(':t', $type);
            $db->bind(':i', $id);
            $db->execute();
        } catch (\Throwable $e) {
            // best-effort
        }
    }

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
                // ignore
            }
        }
        return $n;
    }

    private function flash(): ?array
    {
        $kind = $_GET['flash_kind'] ?? ($_GET['success'] ?? null ? 'success' : ($_GET['error'] ?? null ? 'error' : null));
        $msg = (string) ($_GET['flash_msg'] ?? '');
        if ($kind === 'success' && $msg === '') {
            $msg = \App\Core\LanguageService::translate('seo_app_saved');
        } elseif ($kind === 'error' && $msg === '') {
            $msg = ($_GET['error'] ?? '') === 'empty'
                ? \App\Core\LanguageService::translate('seo_keywords_empty_error')
                : \App\Core\LanguageService::translate('seo_app_save_failed');
        }
        if (!$kind) return null;
        return [
            'kind' => in_array($kind, ['success', 'error', 'warning'], true) ? $kind : 'info',
            'msg'  => $msg,
        ];
    }
}
