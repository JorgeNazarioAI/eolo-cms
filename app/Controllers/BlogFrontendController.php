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

namespace App\Controllers;

use App\Core\BlogHeaderPresenter;
use App\Core\CacheService;
use App\Core\CommentSpamFilter;
use App\Core\Controller;
use App\Models\BlogCategoryModel;
use App\Models\BlogCommentModel;
use App\Models\BlogModel;
use App\Models\BlogTagModel;
use App\Models\SettingsModel;

/**
 * Public blog — listing, taxonomy pages, single article.
 *
 *   GET /blog                       → index(page=?)
 *   GET /blog/buscar?q=             → search()
 *   GET /blog/categoria/:slug       → byCategory($slug, page=?)
 *   GET /blog/etiqueta/:slug        → byTag($slug, page=?)
 *   GET /blog/:slug                 → single($slug)
 *
 * Listings render through a single renderList() pipeline. Sidebar widgets
 * (categories with counts, popular tags, recent posts) are cached for 5 min
 * via CacheService and invalidated by BlogController on every save/delete.
 *
 * Scheduled posts: every listing call lazy-promotes any post whose
 * published_at has passed and status='scheduled' — costs at most one UPDATE
 * per minute (sentinel file gate) so cron isn't required on dev (MAMP).
 */
class BlogFrontendController extends Controller
{
    private BlogModel $blogModel;
    private BlogCategoryModel $categoryModel;
    private BlogTagModel $tagModel;

    private const PER_PAGE = 12;
    private const SIDEBAR_TTL = 300;

    public function __construct()
    {
        $this->blogModel     = new BlogModel();
        $this->categoryModel = new BlogCategoryModel();
        $this->tagModel      = new BlogTagModel();
    }

    public function index(): void
    {
        $this->renderList([], 'Blog', null);
    }

    public function byCategory(string $slug): void
    {
        $cat = $this->categoryModel->findBySlug($slug);
        if (!$cat) { $this->notFound(); return; }

        // Per-category SEO overrides from the seo_meta table.
        $seo = (new \App\Models\SeoMetaModel())->get('category', (int) $cat->id);

        $this->renderList(
            ['category_slug' => $slug],
            'Categoría: ' . $cat->name,
            ['type' => 'category', 'item' => $cat],
            $seo
        );
    }

    public function byTag(string $slug): void
    {
        $tag = $this->tagModel->findBySlug($slug);
        if (!$tag) { $this->notFound(); return; }

        // Per-tag SEO overrides from the seo_meta table.
        $seo = (new \App\Models\SeoMetaModel())->get('tag', (int) $tag->id);

        $this->renderList(
            ['tag_slug' => $slug],
            'Etiqueta: ' . $tag->name,
            ['type' => 'tag', 'item' => $tag],
            $seo
        );
    }

    public function search(): void
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $q = mb_substr($q, 0, 100);

        if (mb_strlen($q) < 3) {
            header('Location: ' . URLROOT . '/blog');
            exit;
        }

        $this->renderList(
            ['q' => $q],
            'Resultados: ' . $q,
            ['type' => 'search', 'query' => $q]
        );
    }

    public function single(string $slug): void
    {
        $post = $this->blogModel->getBySlug($slug);
        if (!$post) { $this->notFound(); return; }

        try { $this->blogModel->incrementViews((int) $post->id); } catch (\Throwable $e) {}

        $catsMap = $this->blogModel->getPostsCategories([(int) $post->id]);
        $tagsMap = $this->blogModel->getPostsTags([(int) $post->id]);
        $categories = $catsMap[(int) $post->id] ?? [];
        $tags       = $tagsMap[(int) $post->id] ?? [];

        $related = $this->blogModel->getRelated((int) $post->id, 3);
        foreach ($related as $r) {
            $r->published_label = $this->humanDate($r->published_at);
            $r->gradient_hue    = abs(crc32((string) $r->slug)) % 360;
        }

        $commentsModel = new BlogCommentModel();
        $commentsCount = $commentsModel->countApproved((int) $post->id);

        // Comments enabled = global toggle ON + per-post toggle ON + within
        // close_after_days window (0 = never close).
        $settingsRaw = (new SettingsModel())->get('blog_settings');
        $cs = is_object($settingsRaw) ? ($settingsRaw->comments ?? null) : null;
        $cs = is_object($cs) ? (array) $cs : (is_array($cs) ? $cs : []);
        $globalOn      = (bool) ($cs['global_enabled']         ?? true);
        $closeAfter    = (int)  ($cs['close_after_days']       ?? 90);
        $gravatarOn    = (bool) ($cs['gravatar_enabled']       ?? true);
        $captchaOn     = (bool) ($cs['math_captcha_enabled']   ?? false);

        $perPostOn = (int) ($post->allow_comments ?? 1) === 1;
        $withinWindow = true;
        if ($closeAfter > 0 && !empty($post->published_at)) {
            $age = (time() - strtotime((string) $post->published_at)) / 86400;
            $withinWindow = $age <= $closeAfter;
        }
        $commentsEnabled = $globalOn && $perPostOn && $withinWindow;

        // Load approved comments + build the threaded tree (1 level).
        $comments = $commentsModel->getByPost((int) $post->id, 100);
        $comments = $this->presentComments($comments, $gravatarOn);

        $post->published_label = $this->humanDate($post->published_at);
        $post->reading_minutes = $this->readingMinutes((string) $post->content);
        $post->gradient_hue    = abs(crc32((string) $post->slug)) % 360;

        $canonical = $this->absoluteUrl('/blog/' . $post->slug);

        // Generate math captcha when the feature is on and the form will render.
        $captcha = null;
        if ($commentsEnabled && $captchaOn) {
            $captcha = \App\Core\CommentSpamFilter::generateCaptcha();
        }

        // Per-post SEO overrides. Posts have no meta columns, so seo_meta is
        // the source of truth for title/description too (useBasic=true).
        $seo = (new \App\Models\SeoMetaModel())->get('post', (int) $post->id);

        $pageData = [
            'title'            => $post->title . ' | ' . SITENAME,
            'meta_description' => $this->shorten(strip_tags((string) ($post->excerpt ?: $post->content)), 160),
            'og_type'          => 'article',
            'canonical_url'    => $canonical,
            'schema_entity_jsonld' => !empty($seo->schema_json) ? str_replace('</', '<\/', $seo->schema_json) : null,
            'post'             => $post,
            'categories'       => $categories,
            'tags'             => $tags,
            'related'          => $related,
            'comments'         => $comments,
            'comments_count'   => $commentsCount,
            'comments_enabled' => $commentsEnabled,
            'comments_closed_reason' =>
                !$globalOn ? 'global_disabled'
                : (!$perPostOn ? 'post_disabled'
                : (!$withinWindow ? 'aged_out' : '')),
            'captcha'          => $captcha,            // null = captcha off
            'author_avatar'    => self::initialsAvatar((string) ($post->author_name ?? '')),
            'show_author'      => (int) ($post->show_author ?? 1) === 1,
        ];
        // Image priority mirrors the editor preview: explicit social image,
        // featured image, then the site-wide default from frontendLayoutData.
        if (!empty($seo->og_image)) {
            $pageData['og_image'] = preg_match('#^https?://#i', (string) $seo->og_image)
                ? (string) $seo->og_image
                : $this->absoluteUrl('/' . ltrim((string) $seo->og_image, '/'));
        } elseif (!empty($post->thumbnail_url)) {
            $pageData['og_image'] = $this->absoluteUrl((string) $post->thumbnail_url);
        }
        $pageData = array_merge($pageData, \App\Models\SeoMetaModel::toHead($seo, true));
        $this->twig('blog/single', $this->frontendLayoutData($pageData));
    }

    /**
     * POST /blog/:slug/comment — anti-spam pipeline + DB insert + redirect.
     *
     * Five layers of defence run in CommentSpamFilter before we touch the DB.
     * On soft-reject (honeypot, time-trap, rate-limit) we redirect with the
     * same success flag so bots can't deduce which filter caught them.
     */
    public function saveComment(string $slug): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Location: ' . URLROOT . '/blog/' . $slug);
            exit;
        }

        // CSRF — strict.
        if (!function_exists('csrf_check') || !csrf_check($_POST['csrf_token'] ?? '')) {
            http_response_code(403);
            die('CSRF inválido.');
        }

        $post = $this->blogModel->getBySlug($slug);
        if (!$post) { $this->notFound(); return; }

        // Re-derive enablement on the server (clients can't bypass by
        // submitting after we hid the form).
        $settingsRaw = (new SettingsModel())->get('blog_settings');
        $cs = is_object($settingsRaw) ? ($settingsRaw->comments ?? null) : null;
        $cs = is_object($cs) ? (array) $cs : (is_array($cs) ? $cs : []);
        $globalOn   = (bool) ($cs['global_enabled']   ?? true);
        $closeAfter = (int)  ($cs['close_after_days'] ?? 90);
        $blacklist  = $cs['spam_keywords']            ?? [];
        $perPostOn  = (int) ($post->allow_comments ?? 1) === 1;
        $withinWindow = true;
        if ($closeAfter > 0 && !empty($post->published_at)) {
            $age = (time() - strtotime((string) $post->published_at)) / 86400;
            $withinWindow = $age <= $closeAfter;
        }
        if (!$globalOn || !$perPostOn || !$withinWindow) {
            // The form should not have been visible; treat as silent reject.
            header('Location: ' . URLROOT . '/blog/' . $slug);
            exit;
        }

        $ipHash = BlogCommentModel::ipHash((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
        $payload = [
            'author_name'  => $_POST['author_name']  ?? '',
            'author_email' => $_POST['author_email'] ?? '',
            'content'      => $_POST['content']      ?? '',
            'website'      => $_POST['website']      ?? '',  // honeypot
            'form_t'       => $_POST['form_t']       ?? 0,   // time-trap
            'captcha_ans'  => $_POST['captcha_ans']  ?? '',
        ];

        // Compose settings for the filter from the persisted blog_settings.
        $filterSettings = [
            'spam_keywords'        => is_array($blacklist) ? $blacklist : (array) $blacklist,
            'max_urls'             => (int) ($cs['max_urls'] ?? 2),
            'math_captcha_enabled' => !empty($cs['math_captcha_enabled']),
            'captcha_expected'     => CommentSpamFilter::expectedCaptchaAnswer(),
        ];

        $verdict = CommentSpamFilter::evaluate($payload, $ipHash, $filterSettings);

        if ($verdict['verdict'] === CommentSpamFilter::HARD_REJECT) {
            // Regenerate the captcha so the user gets a fresh challenge on
            // the retry — otherwise the same wrong answer would still fail.
            if (!empty($cs['math_captcha_enabled'])) {
                CommentSpamFilter::generateCaptcha();
            }
            $code = $verdict['http'] ?? 422;
            http_response_code($code);
            header('Location: ' . URLROOT . '/blog/' . $slug . '?comment_error=' . urlencode($verdict['reason']) . '#comments');
            exit;
        }

        if ($verdict['verdict'] === CommentSpamFilter::SOFT_REJECT) {
            // Same response shape as success — bot can't tell it was caught.
            error_log('[blog.comments] soft-reject reason=' . $verdict['reason'] . ' post=' . $post->id);
            header('Location: ' . URLROOT . '/blog/' . $slug . '?comment_submitted=1');
            exit;
        }

        // ACCEPT or AUTO_SPAM → insert with the verdict's status.
        $status = $verdict['status'] ?? 'pending';

        // Opción B: bypass de moderación para comentaristas establecidos.
        // Aplica solo cuando el verdict ya es ACCEPT (no para AUTO_SPAM —
        // ningún flag de spam debe quedar enmascarado por un email confiable).
        if ($status === 'pending' && !empty($cs['auto_approve_established'])) {
            $cmAuto = new BlogCommentModel();
            $email  = trim((string) $payload['author_email']);
            if ($cmAuto->hasApprovedComments($email)) {
                $status = 'approved';
                error_log('[blog.comments] auto-approved established author email_hash='
                    . substr(hash('sha256', strtolower($email)), 0, 12));
            }
        }

        $parentId = isset($_POST['parent_id']) && (int) $_POST['parent_id'] > 0 ? (int) $_POST['parent_id'] : null;

        $commentsModel = new BlogCommentModel();
        $newId = $commentsModel->create([
            'post_id'      => (int) $post->id,
            'parent_id'    => $parentId,
            'author_name'  => trim((string) $payload['author_name']),
            'author_email' => trim((string) $payload['author_email']),
            'content'      => trim((string) $payload['content']),
            'status'       => $status,
            'ip_hash'      => $ipHash,
            'user_agent'   => $_SERVER['HTTP_USER_AGENT'] ?? null,
        ]);

        if (!$newId) {
            // Silent fail used to redirect with ?comment_submitted=1, hiding the
            // real DB error from the user. Now we surface it. Email is hashed
            // in the log to avoid PII leakage.
            error_log(sprintf(
                '[blog.comments] DB insert failed post=%d email_hash=%s reason=db_error',
                (int) $post->id,
                substr(hash('sha256', strtolower(trim((string) $payload['author_email']))), 0, 12)
            ));
            header('Location: ' . URLROOT . '/blog/' . $slug . '?comment_error=db_error#comments');
            exit;
        }

        error_log('[blog.comments] stored id=' . $newId . ' status=' . $status . ' post=' . $post->id);
        header('Location: ' . URLROOT . '/blog/' . $slug . '?comment_submitted=1#comments');
        exit;
    }

    /**
     * Shape comments for the template:
     *  - parse threading (parent_id) into a {root: [], children: {parent_id: []}} map
     *  - add gravatar_url + initials_avatar fallback
     *  - add human dates
     */
    private function presentComments(array $rows, bool $gravatarOn): array
    {
        $children = [];
        $roots    = [];
        foreach ($rows as $r) {
            $r->created_label = $this->humanDateTime($r->created_at ?? '');
            if ($gravatarOn && !empty($r->author_email)) {
                $r->avatar = 'https://www.gravatar.com/avatar/'
                           . md5(strtolower(trim((string) $r->author_email)))
                           . '?s=64&d=mp';
            } else {
                $r->avatar = self::initialsAvatar((string) $r->author_name);
            }
            if (!empty($r->parent_id)) {
                $children[(int) $r->parent_id][] = $r;
            } else {
                $r->replies = [];
                $roots[] = $r;
            }
        }
        // Attach replies (1 level only; orphans of deleted parents are top-level).
        foreach ($roots as $root) {
            $root->replies = $children[(int) $root->id] ?? [];
        }
        return $roots;
    }

    private function humanDateTime(?string $iso): string
    {
        if (!$iso) return '';
        $ts = strtotime($iso);
        if (!$ts) return '';
        $months = ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
        return date('d', $ts) . ' ' . $months[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts) . ' · ' . date('H:i', $ts);
    }

    // ─── Internals ───────────────────────────────────────────────────────

    private function renderList(array $extraFilters, string $title, ?array $context, ?object $seo = null): void
    {
        $this->lazyPromoteScheduled();

        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $offset = ($page - 1) * self::PER_PAGE;

        $filters = array_merge([
            'status' => 'published',
            'limit'  => self::PER_PAGE,
            'offset' => $offset,
            'sort'   => 'recent',
        ], $extraFilters);

        $posts = $this->blogModel->getAll($filters);
        $total = $this->blogModel->getTotalCount($filters);

        $postIds = array_map(fn ($p) => (int) $p->id, $posts);
        $catsMap = $this->blogModel->getPostsCategories($postIds);
        $tagsMap = $this->blogModel->getPostsTags($postIds);

        foreach ($posts as $p) {
            $p->categories       = $catsMap[(int) $p->id] ?? [];
            $p->tags             = $tagsMap[(int) $p->id] ?? [];
            $p->excerpt_short    = $this->shorten($p->excerpt ?: strip_tags((string) $p->content));
            $p->published_label  = $this->humanDate($p->published_at);
            $p->gradient_hue     = abs(crc32((string) $p->slug)) % 360;
            // Reading time también en el listado — pure-CPU, ~0.15ms por post.
            // El list-layout lo expone visiblemente; los otros lo ignoran.
            $p->reading_minutes  = $this->readingMinutes((string) $p->content);
        }

        $pages = max(1, (int) ceil($total / self::PER_PAGE));

        $settings     = new SettingsModel();
        $blogSettings = $settings->get('blog_settings') ?: (object) ['layout' => 'grid'];

        // Header config — sanitize, present (resolve image_url + auto color),
        // then override the title/subtitle on contextual pages so the editor's
        // "Nuestro Blog" default doesn't paint over "Marketing" / "#seo" / etc.
        $headerRaw = (array) ($blogSettings->header ?? []);
        $header    = BlogHeaderPresenter::present(BlogHeaderPresenter::sanitize($headerRaw));
        $header    = $this->applyContextualHeader($header, $context, $total);

        // Pre-compute CSS once — the template renders it inside a nonce'd <style>.
        $header['css'] = BlogHeaderPresenter::renderCss($header);

        // SEO overrides for taxonomy pages (category / tag). Uses toHead()
        // with useBasic=true so meta_title and meta_description override the
        // computed "Categoría: X" defaults when the admin sets them.
        $seoOverrides = $seo ? \App\Models\SeoMetaModel::toHead($seo, true) : [];

        $this->twig('blog/index', $this->frontendLayoutData(array_merge([
            'title'         => $title . ' | ' . SITENAME,
            'posts'         => $posts,
            'layout'        => $blogSettings->layout ?? 'grid',
            'page'          => $page,
            'pages'         => $pages,
            'total_posts'   => $total,
            'context'       => $context,
            'header'        => $header,
            'sidebar'       => $this->sidebarData(),
            'current_query' => (string) ($_GET['q'] ?? ''),
            'schema_entity_jsonld' => !empty($seo->schema_json) ? str_replace('</', '<\/', $seo->schema_json) : null,
        ], $seoOverrides)));
    }

    /**
     * Contextual title/subtitle override for /blog/categoria/:slug, /blog/etiqueta/:slug
     * and /blog/buscar. The editor's defaults stay only on the bare /blog index.
     */
    private function applyContextualHeader(array $header, ?array $context, int $total): array
    {
        if (!$context) return $header;

        switch ($context['type']) {
            case 'category':
                $header['title']    = (string) ($context['item']->name ?? $header['title']);
                $desc = trim((string) ($context['item']->description ?? ''));
                $header['subtitle'] = $desc !== '' ? $desc : $header['subtitle'];
                break;
            case 'tag':
                $header['title'] = '#' . (string) ($context['item']->name ?? '');
                // subtítulo intencionalmente sin tocar — editor's default
                break;
            case 'search':
                $header['title']    = 'Resultados: ' . (string) ($context['query'] ?? '');
                $header['subtitle'] = $total . ' ' . ($total === 1 ? 'artículo' : 'artículos');
                break;
        }
        return $header;
    }

    private function sidebarData(): array
    {
        $cache = new CacheService();
        $hit = $cache->get('blog:sidebar:v2', self::SIDEBAR_TTL);
        if (is_string($hit)) {
            $decoded = json_decode($hit);
            if (is_object($decoded) && is_array($decoded->categories ?? null)
                && is_array($decoded->tags ?? null) && is_array($decoded->recent ?? null)) {
                return (array) $decoded;
            }
        }

        $cats = $this->categoryModel->getAllWithCounts();
        $cats = array_values(array_filter($cats, fn ($c) => (int) $c->post_count > 0));

        $popularTags = $this->tagModel->getPopular(20);

        $recent = $this->blogModel->getAll([
            'status' => 'published', 'limit' => 5, 'offset' => 0, 'sort' => 'recent',
        ]);
        foreach ($recent as $r) {
            $r->published_label = $this->humanDate($r->published_at);
        }

        $data = [
            'categories' => $cats,
            'tags'       => $popularTags,
            'recent'     => $recent,
        ];

        $encoded = json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
        if ($encoded !== false) {
            $cache->set('blog:sidebar:v2', $encoded);
        }
        return $data;
    }

    /** Sentinel-gated promotion of scheduled posts; ≤ 1 UPDATE / 60 s. */
    private function lazyPromoteScheduled(): void
    {
        $sentinel = APPROOT . '/storage/cache/blog_scheduled_check.txt';
        $dir = dirname($sentinel);
        if (!is_dir($dir)) @mkdir($dir, 0775, true);

        $last = is_file($sentinel) ? (int) @filemtime($sentinel) : 0;
        if (time() - $last < 60) return;

        try { $this->blogModel->publishDueScheduled(); } catch (\Throwable $e) {
            error_log('[blog] lazy scheduler failed: ' . $e->getMessage());
            return;
        }
        @touch($sentinel);

        // Piggyback on the same frontend hit to run the trash purge — but
        // only every 6 hours, since posts in trash sit for ≥ 30 days.
        $this->lazyPurgeTrash();
    }

    private function lazyPurgeTrash(): void
    {
        $sentinel = APPROOT . '/storage/cache/blog_purge_check.txt';
        $last = is_file($sentinel) ? (int) @filemtime($sentinel) : 0;
        if (time() - $last < 6 * 3600) return;

        try { $this->blogModel->purgeTrashOlderThan(30); } catch (\Throwable $e) {
            error_log('[blog] lazy purge failed: ' . $e->getMessage());
            return;
        }
        @touch($sentinel);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    private function shorten(string $text, int $max = 120): string
    {
        $text = trim($text);
        if ($text === '') return '';
        return mb_strimwidth($text, 0, $max, '…');
    }

    private function humanDate(?string $isoDate): string
    {
        if (!$isoDate) return '';
        $ts = strtotime($isoDate);
        if (!$ts) return '';
        $months = ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
        return date('d', $ts) . ' ' . $months[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
    }

    /** Server-side reading time. ~200 wpm Spanish prose. */
    private function readingMinutes(string $content): int
    {
        $plain = trim(strip_tags($content));
        if ($plain === '') return 1;
        $words = max(1, str_word_count(preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $plain) ?? ''));
        return max(1, (int) round($words / 200));
    }

    private function absoluteUrl(string $path): string
    {
        $base = rtrim(URLROOT, '/');
        if (!preg_match('#^https?://#i', $base)) {
            $scheme = (($_SERVER['HTTPS'] ?? '') === 'on') ? 'https' : 'http';
            $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $base = $scheme . '://' . $host . $base;
        }
        return $base . '/' . ltrim($path, '/');
    }

    /**
     * SVG initials avatar — `data:` URI, no extra asset. Deterministic colour
     * per name so the same author always gets the same swatch.
     */
    public static function initialsAvatar(string $name): string
    {
        $name = trim($name);
        if ($name === '') $name = '?';
        $parts = preg_split('/\s+/', $name) ?: [$name];
        $initials = mb_strtoupper(
            mb_substr($parts[0], 0, 1) . (isset($parts[1]) ? mb_substr($parts[1], 0, 1) : '')
        );
        $hue = abs(crc32($name)) % 360;
        $bg = "hsl($hue, 60%, 45%)";

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="48" height="48">'
             . '<circle cx="32" cy="32" r="32" fill="' . htmlspecialchars($bg, ENT_QUOTES) . '"/>'
             . '<text x="50%" y="55%" text-anchor="middle" dominant-baseline="middle"'
             . ' font-family="system-ui, sans-serif" font-weight="700" font-size="24" fill="#fff">'
             . htmlspecialchars($initials, ENT_QUOTES) . '</text></svg>';
        return 'data:image/svg+xml;utf8,' . rawurlencode($svg);
    }

    private function notFound(): void
    {
        http_response_code(404);
        $this->twig('errors/404', $this->frontendLayoutData([
            'title'       => '404 - No Encontrado',
            'meta_robots' => 'noindex, follow',
        ]));
    }
}
