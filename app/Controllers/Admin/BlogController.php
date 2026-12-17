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

use App\Core\CacheService;
use App\Core\Database;
use App\Core\HtmlSanitizer;
use App\Models\BlogModel;
use App\Models\BlogCategoryModel;
use App\Models\BlogCommentModel;
use App\Models\BlogTagModel;
use App\Models\MediaModel;
use App\Services\BlogAutosaveService;
use App\Services\BlogAutosaveSchema;
use App\Services\SeoSchemaValidator;

class BlogController extends BaseAdminController
{
    private $blogModel;
    private $categoryModel;
    private $tagModel;
    private $mediaModel;

    public function __construct()
    {
        parent::__construct();
        $this->requireRole('CLIENT_ADMIN'); // Asegurar permisos
        try {
            BlogAutosaveSchema::ensure(self::pdo());
        } catch (\Throwable $error) {
            // Draft recovery is optional. A missing schema must not make the
            // article list or editor form unavailable during an upgrade.
            app_log('[blog] autosave schema migration failed (' . get_class($error) . ', code ' . $error->getCode() . ').');
        }
        $this->blogModel = new BlogModel();
        $this->categoryModel = new BlogCategoryModel();
        $this->tagModel = new BlogTagModel();
        $this->mediaModel = new MediaModel();
    }

    // --- ARTÍCULOS ---

    public function index()
    {
        // Tab filter: ?tab=all | published | drafts | scheduled | trash.
        $tab = (string) ($_GET['tab'] ?? 'all');
        $page    = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 25;
        $filters = ['limit' => $perPage, 'offset' => ($page - 1) * $perPage];
        switch ($tab) {
            case 'published': $filters['status'] = 'published'; break;
            case 'drafts':    $filters['status'] = 'draft';     break;
            case 'scheduled': $filters['status'] = 'scheduled'; break;
            case 'trash':     $filters['status'] = 'trash';     break;
            // 'all' → no status filter; soft-deleted excluded by default
        }

        // Search (title/excerpt/content via BlogModel::getAll already supports it).
        $search = trim((string) ($_GET['q'] ?? ''));
        if ($search !== '') {
            $filters['q'] = mb_substr($search, 0, 100);
        }

        $posts = $this->blogModel->getAll($filters) ?: [];
        foreach ($posts as $p) {
            $p->published_at_fmt = $p->published_at ? date('d/m/Y', strtotime($p->published_at)) : '';
            $p->deleted_at_fmt   = !empty($p->deleted_at) ? date('d/m/Y H:i', strtotime($p->deleted_at)) : '';
            $p->in_trash         = !empty($p->deleted_at);
        }

        $total  = $this->blogModel->getTotalCount($filters);
        $pages  = max(1, (int) ceil($total / $perPage));
        $counts = $this->blogModel->countByStatus();

        $this->twig('admin/blog/index', $this->adminLayoutData([
            'active_key' => 'blog.posts',
            'title'      => 'Blog - Todos los Artículos',
            'posts'      => $posts,
            'tab'        => $tab,
            'counts'     => $counts,
            'search'     => $search,
            'page'       => $page,
            'pages'      => $pages,
            'total'      => $total,
        ]));
    }

    public function create()
    {
        // Default values for a brand-new post (sensible UX defaults).
        $post = (object) [
            'id' => null,
            'title' => '',
            'slug' => '',
            'content' => '',
            'excerpt' => '',
            'featured_image_id' => null,
            'thumbnail_url' => '',
            'status' => 'draft',
            'show_author' => 1,
            'published_at' => null,
        ];

        $formState = $this->restoreRejectedForm(0, $post, null, [], '', null);
        $post = $formState['post'];
        $post->content = HtmlSanitizer::clean((string) ($post->content ?? ''));
        $draft = $formState['draft'] ?? $this->recoverableDraft(0);

        $this->twig('admin/blog/form', $this->adminLayoutData([
            'active_key'        => 'blog.posts',
            'title'             => 'Añadir Nuevo Artículo',
            'categories_tree'   => $this->categoryModel->getTree(),
            'post'              => $post,
            'seo'               => $formState['seo'],
            'post_category_ids' => $formState['category_ids'],
            'post_tags_csv'     => $formState['tags_csv'],
            'featured_media'    => $formState['featured_media'],
            'draft'             => $draft,
            'form_errors'       => $formState['errors'],
            'default_og_image'  => $this->defaultOgImage(),
            'comments_global_enabled' => $this->commentsGloballyEnabled(),
        ]));
    }

    /** Read just the global toggle from blog_settings — used by the form warning. */
    private function commentsGloballyEnabled(): bool
    {
        $raw = (new \App\Models\SettingsModel())->get('blog_settings');
        $cs  = is_object($raw) ? ($raw->comments ?? null) : null;
        $cs  = is_object($cs) ? (array) $cs : (is_array($cs) ? $cs : []);
        return (bool) ($cs['global_enabled'] ?? false);
    }

    /** Keep rejected form data in this editor session so validation is recoverable. */
    private function restoreRejectedForm(int $postId, object $post, ?object $seo, array $categoryIds, string $tagsCsv, $featuredMedia): array
    {
        $state = [
            'post' => $post,
            'seo' => $seo,
            'category_ids' => $categoryIds,
            'tags_csv' => $tagsCsv,
            'featured_media' => $featuredMedia,
            'errors' => [],
        ];
        $saved = $_SESSION['blog_seo_rejected_form'] ?? null;
        if (!is_array($saved) || (int) ($saved['post_id'] ?? -1) !== $postId) return $state;
        unset($_SESSION['blog_seo_rejected_form']);

        $input = is_array($saved['input'] ?? null) ? $saved['input'] : [];
        foreach (['title', 'slug', 'content', 'excerpt', 'status', 'published_at', 'edit_version'] as $field) {
            if (array_key_exists($field, $input)) $post->{$field} = $input[$field];
        }
        $post->show_author = empty($input['show_author']) ? 0 : 1;
        $post->allow_comments = empty($input['allow_comments']) ? 0 : 1;
        $post->featured_image_id = !empty($input['featured_image_id']) ? (int) $input['featured_image_id'] : null;

        $seoValues = \App\Models\SeoMetaModel::fromPost($input);
        $seoValues['schema_json'] = (string) ($input['seo_meta_schema'] ?? '');
        $state['seo'] = (object) array_merge(is_object($seo) ? (array) $seo : [], $seoValues);
        $state['category_ids'] = array_map('intval', (array) ($input['categories'] ?? []));
        $state['tags_csv'] = (string) ($input['tags'] ?? '');

        $mediaId = (int) ($post->featured_image_id ?? 0);
        $state['featured_media'] = $mediaId > 0 ? $this->mediaModel->findById($mediaId) : null;
        $state['draft'] = [
            'base_version' => (int) ($input['edit_version'] ?? 0),
            'save_version' => (int) ($input['draft_version'] ?? 0),
            'payload' => [],
        ];
        $state['errors'] = ['schema' => (string) ($saved['errors']['schema'] ?? '')];
        return $state;
    }

    private function defaultOgImage(): string
    {
        $settings = (new \App\Models\SettingsModel())->get('seo');
        $path = trim((string) ($settings->og_image ?? ''));
        if ($path === '') return URLROOT . '/imag/logo-eolo-web-white.svg';
        if (preg_match('#^https?://#i', $path)) return $path;
        return URLROOT . '/' . ltrim($path, '/');
    }

    public function edit($id)
    {
        $post = $this->blogModel->getById((int) $id);
        if (!$post) {
            header('Location: ' . URLROOT . '/admin/blog?error=1');
            exit;
        }

        $post->content = HtmlSanitizer::clean((string) $post->content);

        // Featured media: resolve URL for the preview tile.
        $featuredMedia = null;
        if (!empty($post->featured_image_id)) {
            $featuredMedia = $this->mediaModel->findById((int) $post->featured_image_id);
        }

        // Current categories + tags (batched calls, so the same shape we use
        // on the frontend listing — keeps the pattern uniform).
        $catsMap = $this->blogModel->getPostsCategories([(int) $post->id]);
        $tagsMap = $this->blogModel->getPostsTags([(int) $post->id]);
        $categoryIds = array_map(fn ($c) => (int) $c->id, $catsMap[(int) $post->id] ?? []);
        $tagNames    = array_map(fn ($t) => (string) $t->name, $tagsMap[(int) $post->id] ?? []);

        $seo = (new \App\Models\SeoMetaModel())->get('post', (int) $post->id);
        $formState = $this->restoreRejectedForm((int) $post->id, $post, $seo, $categoryIds, implode(', ', $tagNames), $featuredMedia);
        $post = $formState['post'];
        $post->content = HtmlSanitizer::clean((string) ($post->content ?? ''));

        $this->twig('admin/blog/form', $this->adminLayoutData([
            'active_key'        => 'blog.posts',
            'title'             => 'Editar Artículo',
            'categories_tree'   => $this->categoryModel->getTree(),
            'post'              => $post,
            'seo'               => $formState['seo'],
            'post_category_ids' => $formState['category_ids'],
            'post_tags_csv'     => $formState['tags_csv'],
            'featured_media'    => $formState['featured_media'],
            'draft'             => $formState['draft'] ?? $this->recoverableDraft((int) $post->id),
            'form_errors'       => $formState['errors'],
            'default_og_image'  => $this->defaultOgImage(),
            'comments_global_enabled' => $this->commentsGloballyEnabled(),
        ]));
    }

    private function recoverableDraft(int $postId): array
    {
        try {
            $draft = (new BlogAutosaveService(self::pdo()))->read($postId, (int) $this->currentUser->id);
        } catch (\Throwable $error) {
            app_log('[blog] private draft recovery unavailable (' . get_class($error) . ', code ' . $error->getCode() . ').');
            return ['base_version' => 0, 'save_version' => 0, 'payload' => []];
        }
        $mediaId = (int) ($draft['payload']['featured_image_id'] ?? 0);
        if ($mediaId > 0) {
            $item = $this->mediaModel->findById($mediaId);
            if ($item && empty($item->deleted_at) && ($item->kind ?? '') === 'image') {
                $draft['featured'] = $this->mediaModel->pickerItem($item);
            }
        }
        return $draft;
    }

    public function autosave($id): void
    {
        $this->requirePost();
        header('Cache-Control: no-store');
        $args = array_map(static fn ($value) => filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 4294967294],
        ]), [$id, $_POST['edit_version'] ?? null, $_POST['draft_version'] ?? null]);
        if (in_array(false, $args, true)) {
            $this->json(['ok' => false, 'message' => t('blog_draft_invalid')], 422);
        }
        try {
            $service = new BlogAutosaveService(self::pdo());
            $result = $service->save($args[0], (int) $this->currentUser->id, $args[1], $args[2], $_POST);
        } catch (\LengthException $error) {
            $this->json(['ok' => false, 'message' => t('blog_draft_too_large')], 422);
        } catch (\Throwable $error) {
            app_log('[blog] private draft could not be saved.');
            $this->json(['ok' => false, 'message' => t('blog_draft_error')], 503);
        }
        $this->json($result, $result['ok'] ? 200 : 409);
    }

    /**
     * POST /admin/blog/save — create or update, atomically.
     *
     * - Sanitizes title, slug (dedup via -2, -3), status enum.
     * - 'scheduled' status with published_at in the future stays scheduled
     *   until the cron / lazy-trigger promotes it to 'published'.
     * - Categories + tags written in the same transaction as the post.
     * - On failure: rolls back fully (no orphan post without its taxonomy).
     */
    public function save()
    {
        $this->requirePost();

        // CSRF — pattern used by the rest of the admin in this codebase.
        if (function_exists('csrf_check') && !csrf_check($_POST['csrf_token'] ?? '')) {
            http_response_code(403);
            die('CSRF inválido.');
        }

        $editingId = max(0, (int) ($_POST['id'] ?? 0));
        $schemaErrors = SeoSchemaValidator::validate((string) ($_POST['seo_meta_schema'] ?? ''), true);
        if ($schemaErrors !== []) {
            $_SESSION['blog_seo_rejected_form'] = [
                'post_id' => $editingId,
                'input' => $_POST,
                'errors' => ['schema' => $schemaErrors[0]],
            ];
            header('Location: ' . URLROOT . ($editingId > 0 ? '/admin/blog/edit/' . $editingId : '/admin/blog/create'), true, 303);
            exit;
        }

        $title = trim((string) ($_POST['title'] ?? ''));
        if ($title === '') {
            header('Location: ' . URLROOT . '/admin/blog?error=missing_title');
            exit;
        }
        $title = mb_substr($title, 0, 255);

        // Slug: user-supplied, or auto from title with proper transliteration.
        $rawSlug = trim((string) ($_POST['slug'] ?? ''));
        $slug = $rawSlug !== '' ? BlogTagModel::slugify($rawSlug) : BlogTagModel::slugify($title);
        if ($slug === '') $slug = 'post-' . time();
        $slug = $this->dedupSlug($slug, (int) ($_POST['id'] ?? 0));

        // Status whitelist.
        $allowedStatus = ['draft', 'published', 'scheduled'];
        $status = (string) ($_POST['status'] ?? 'draft');
        if (!in_array($status, $allowedStatus, true)) $status = 'draft';

        // published_at handling. Three paths:
        //   - status=published  → now() (or keep existing if it was already set)
        //   - status=scheduled  → required, parse provided datetime
        //   - status=draft      → null
        $publishedAt = null;
        $rawWhen = trim((string) ($_POST['published_at'] ?? ''));
        if ($status === 'published') {
            $publishedAt = $rawWhen !== '' ? self::parseDateTime($rawWhen) : date('Y-m-d H:i:s');
            if (!$publishedAt) $publishedAt = date('Y-m-d H:i:s');
        } elseif ($status === 'scheduled') {
            $publishedAt = self::parseDateTime($rawWhen);
            if (!$publishedAt || strtotime($publishedAt) <= time()) {
                // Programar para el futuro o nada — sin futuro válido se queda draft.
                $status = 'draft';
                $publishedAt = null;
            }
        }

        $data = [
            'title' => $title,
            'slug'  => $slug,
            'content' => HtmlSanitizer::clean(is_string($_POST['content'] ?? null) ? $_POST['content'] : ''),
            'excerpt' => mb_substr((string) ($_POST['excerpt'] ?? ''), 0, 1000),
            'featured_image_id' => !empty($_POST['featured_image_id']) ? (int) $_POST['featured_image_id'] : null,
            'status' => $status,
            'show_author' => empty($_POST['show_author']) ? 0 : 1,
            // allow_comments: checkbox semantics — present + truthy → 1, absent → 0.
            // The form always includes the checkbox (or omits it on uncheck), so
            // "absent" = unchecked by editor.
            'allow_comments' => empty($_POST['allow_comments']) ? 0 : 1,
            'author_id' => $this->currentUser->id,
            'published_at' => $publishedAt,
        ];

        $categoryIds = array_map('intval', (array) ($_POST['categories'] ?? []));
        $rawTagsCsv  = (string) ($_POST['tags'] ?? '');
        $tagNames    = self::parseTagsCsv($rawTagsCsv);

        // Single transaction.
        $pdo = self::pdo();
        try {
            $pdo->beginTransaction();

            $drafts = new BlogAutosaveService($pdo);
            $editingId = (int) ($_POST['id'] ?? 0);
            if ($editingId > 0) {
                $postId = $editingId;
                $expected = (int) ($_POST['edit_version'] ?? 0);
                if (!$drafts->claimPostVersion($postId, $expected)) {
                    $pdo->rollBack();
                    if ($this->wantsJson()) {
                        $this->json(['ok' => false, 'message' => t('blog_draft_conflict')], 409);
                    }
                    http_response_code(409);
                    echo e(t('blog_draft_conflict'));
                    return;
                }
                // Detect silent failures in update — Database::execute()
                // swallows PDOException and returns false, so we have to
                // check the return value or the transaction would commit a
                // no-op.
                if (!$this->blogModel->update($postId, $data)) {
                    throw new \RuntimeException('Update failed (rolled back)');
                }
                $action = 'UPDATE_BLOG_POST';
            } else {
                $postId = (int) $this->blogModel->create($data);
                if (!$postId) throw new \RuntimeException('Insert failed');
                $action = 'CREATE_BLOG_POST';
            }

            $this->blogModel->savePostCategories($postId, $categoryIds);
            $this->blogModel->savePostTags($postId, $tagNames);
            $drafts->clear($editingId, (int) $this->currentUser->id, (int) ($_POST['draft_version'] ?? 0));

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[blog] save failed: ' . $e->getMessage());
            if ($this->wantsJson()) {
                $this->json(['ok' => false, 'message' => t('blog_draft_error')], 503);
            }
            header('Location: ' . URLROOT . '/admin/blog?error=save_failed');
            exit;
        }

        // Advanced SEO layer (title/desc/canonical/robots/OG). Saved after the
        // post commit — it's not part of the post's write atomicity.
        (new \App\Models\SeoMetaModel())->save('post', (int) $postId, \App\Models\SeoMetaModel::fromPost($_POST));

        try {
            \App\Core\Apps\HookManager::instance()->doAction('post.saved', $postId, !empty($_POST['id']) ? 'edit' : 'create', $data);
        } catch (\Throwable $e) {
            app_log('[apps] hook post.saved failed: ' . $e->getMessage());
        }

        $this->auditModel->log($this->currentUser->id, $action, 'blog', $postId, [
            'slug' => $slug, 'status' => $status,
        ]);

        $this->invalidateFrontendCache();

        $redirect = URLROOT . '/admin/blog?success=1';
        if ($this->wantsJson()) {
            $this->json(['ok' => true, 'redirect' => $redirect]);
        }
        header('Location: ' . $redirect, true, 303);
        exit;
    }

    /**
     * GET /admin/blog/tags/suggest?q= — JSON autocomplete for the tags input.
     * Returns up to 10 matches; 403 if not authenticated as EDITOR+.
     */
    public function tagsSuggest()
    {
        $this->requireRole('EDITOR');
        $q = (string) ($_GET['q'] ?? '');
        $items = $this->tagModel->suggest($q, 10);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'items' => array_map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name, 'slug' => $r->slug], $items),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    /** Make slug unique. If `$ignoreId` matches an existing slug, keep it. */
    private function dedupSlug(string $base, int $ignoreId = 0): string
    {
        $db = Database::getInstance();
        $slug = $base;
        $n = 2;
        while (true) {
            $db->query("SELECT id FROM blog_posts WHERE slug = :s LIMIT 1");
            $db->bind(':s', $slug);
            $row = $db->single();
            if (!$row || (int) $row->id === $ignoreId) return $slug;
            $slug = $base . '-' . $n++;
            if ($n > 1000) return $base . '-' . time();
        }
    }

    /** Accept several common datetime formats; return Y-m-d H:i:s or null. */
    private static function parseDateTime(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') return null;
        $ts = strtotime($raw);
        return $ts ? date('Y-m-d H:i:s', $ts) : null;
    }

    /** Split CSV input, trim, drop empties. Real dedupe + cap happens in BlogModel::savePostTags. */
    private static function parseTagsCsv(string $csv): array
    {
        $out = [];
        foreach (preg_split('/[,;\n]+/', $csv) ?: [] as $piece) {
            $name = trim($piece);
            if ($name !== '') $out[] = $name;
        }
        return $out;
    }

    /** Reach the raw PDO from the Database singleton for transactions. */
    private static function pdo(): \PDO
    {
        static $ref;
        if (!$ref) {
            $ref = new \ReflectionProperty(Database::class, 'dbh');
            $ref->setAccessible(true);
        }
        return $ref->getValue(Database::getInstance());
    }

    /** Invalidate any frontend caches (sidebar widgets) after a write. */
    private function invalidateFrontendCache(): void
    {
        if (!class_exists(CacheService::class)) return;
        try {
            (new CacheService())->clearAll();
        } catch (\Throwable $e) {
            error_log('[blog] cache invalidation failed: ' . $e->getMessage());
        }
    }

    /** Soft delete — moves the post to the trash bin. */
    public function delete($id)
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
        $this->csrfOrDie();

        $this->blogModel->softDelete((int) $id);
        $this->auditModel->log($this->currentUser->id, 'TRASH_BLOG_POST', 'blog', (int) $id);
        $this->invalidateFrontendCache();

        header('Location: ' . URLROOT . '/admin/blog?success=trashed');
        exit;
    }

    /** Restore a trashed post. */
    public function restore($id)
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
        $this->csrfOrDie();

        $this->blogModel->restore((int) $id);
        $this->auditModel->log($this->currentUser->id, 'RESTORE_BLOG_POST', 'blog', (int) $id);
        $this->invalidateFrontendCache();

        header('Location: ' . URLROOT . '/admin/blog?tab=trash&success=restored');
        exit;
    }

    /**
     * Permanent delete — destructive, irreversible. Allowed for CLIENT_ADMIN+
     * (and SUPER_ADMIN by inheritance). The controller's constructor already
     * gates by CLIENT_ADMIN; this check is defense-in-depth.
     */
    public function deletePermanent($id)
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
        $this->csrfOrDie();
        $this->requireRole('CLIENT_ADMIN');

        $this->blogModel->permanentDelete((int) $id);
        $this->auditModel->log($this->currentUser->id, 'PERMANENT_DELETE_BLOG_POST', 'blog', (int) $id);
        $this->invalidateFrontendCache();

        header('Location: ' . URLROOT . '/admin/blog?tab=trash&success=deleted');
        exit;
    }

    /** Duplicate a post — clones into draft with shared featured image. */
    public function duplicate($id)
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
        $this->csrfOrDie();

        // dedupSlug is private on the controller; pass a thunk to the model.
        $newId = $this->blogModel->duplicate(
            (int) $id,
            (int) $this->currentUser->id,
            fn ($base) => $this->dedupSlug($base, 0)
        );

        if (!$newId) {
            header('Location: ' . URLROOT . '/admin/blog?error=duplicate_failed');
            exit;
        }

        $this->auditModel->log(
            $this->currentUser->id, 'DUPLICATE_BLOG_POST', 'blog', $newId,
            ['source_id' => (int) $id]
        );

        // Land on the edit page so the user can adjust the clone immediately.
        header('Location: ' . URLROOT . '/admin/blog/edit/' . $newId);
        exit;
    }

    /**
     * Bulk action handler — receives a list of post IDs + an action label.
     *
     *   POST /admin/blog/bulk
     *     csrf_token, action=trash|restore|delete|duplicate, ids[]=…
     */
    public function bulk()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
        $this->csrfOrDie();

        $action = (string) ($_POST['action'] ?? '');
        $ids    = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        if (!$ids || !in_array($action, ['trash', 'restore', 'delete', 'duplicate'], true)) {
            header('Location: ' . URLROOT . '/admin/blog');
            exit;
        }

        $tabReturn = '';
        foreach ($ids as $id) {
            switch ($action) {
                case 'trash':
                    $this->blogModel->softDelete($id);
                    $this->auditModel->log($this->currentUser->id, 'TRASH_BLOG_POST', 'blog', $id);
                    break;
                case 'restore':
                    $this->blogModel->restore($id);
                    $this->auditModel->log($this->currentUser->id, 'RESTORE_BLOG_POST', 'blog', $id);
                    $tabReturn = 'trash';
                    break;
                case 'delete':
                    $this->requireRole('CLIENT_ADMIN');
                    $this->blogModel->permanentDelete($id);
                    $this->auditModel->log($this->currentUser->id, 'PERMANENT_DELETE_BLOG_POST', 'blog', $id);
                    $tabReturn = 'trash';
                    break;
                case 'duplicate':
                    $newId = $this->blogModel->duplicate(
                        $id, (int) $this->currentUser->id,
                        fn ($base) => $this->dedupSlug($base, 0)
                    );
                    if ($newId) {
                        $this->auditModel->log(
                            $this->currentUser->id, 'DUPLICATE_BLOG_POST', 'blog', $newId,
                            ['source_id' => $id]
                        );
                    }
                    break;
            }
        }

        $this->invalidateFrontendCache();

        $location = URLROOT . '/admin/blog?success=bulk_' . $action;
        if ($tabReturn) $location .= '&tab=' . $tabReturn;
        header('Location: ' . $location);
        exit;
    }

    private function csrfOrDie(): void
    {
        if (function_exists('csrf_check') && !csrf_check($_POST['csrf_token'] ?? '')) {
            http_response_code(403);
            die('CSRF inválido.');
        }
    }

    // ─── COMENTARIOS ─────────────────────────────────────────────────────

    /**
     * GET /admin/blog/comments(?tab=pending|approved|spam|trash)
     *
     * Listing with status filter + bulk actions. Same pestañas/bulk pattern
     * we already use for blog posts and pages — UI mostly mirrors that.
     */
    public function comments(): void
    {
        // EDITOR puede aprobar/spam; permanent delete pide CLIENT_ADMIN
        // (gated en deleteComment() y bulkComments delete case).
        $this->requireRole('EDITOR');

        $tab = (string) ($_GET['tab'] ?? 'pending');
        $filters = ['limit' => 50];
        switch ($tab) {
            case 'pending':  $filters['status'] = 'pending';  break;
            case 'approved': $filters['status'] = 'approved'; break;
            case 'spam':     $filters['status'] = 'spam';     break;
            case 'trash':    $filters['status'] = 'trash';    break;
            // 'all' → no status filter
        }

        if (!empty($_GET['q'])) {
            $filters['q'] = mb_substr((string) $_GET['q'], 0, 100);
        }

        $cm = new BlogCommentModel();
        $rows = $cm->getAll($filters);
        foreach ($rows as $c) {
            $c->created_label = $c->created_at ? date('d/m/Y H:i', strtotime($c->created_at)) : '';
            $c->in_trash      = !empty($c->deleted_at);
            $c->snippet       = mb_strimwidth(strip_tags((string) $c->content), 0, 160, '…');
        }

        $counts = $cm->countByStatus();

        $this->twig('admin/blog/comments', $this->adminLayoutData([
            'active_key' => 'blog.comments',
            'title'      => 'Comentarios',
            'comments'   => $rows,
            'tab'        => $tab,
            'counts'     => $counts,
            'q'          => (string) ($_GET['q'] ?? ''),
        ]));
    }

    /** POST /admin/blog/comments/approve/:id */
    public function approveComment($id): void
    {
        $this->requireRole('EDITOR');
        $this->requirePost();
        $this->csrfOrDie();

        (new BlogCommentModel())->setStatus((int) $id, 'approved');
        $this->auditModel->log($this->currentUser->id, 'APPROVE_COMMENT', 'blog_comments', (int) $id);
        $this->invalidateFrontendCache();

        header('Location: ' . URLROOT . '/admin/blog/comments?success=approved');
        exit;
    }

    /** POST /admin/blog/comments/spam/:id */
    public function spamComment($id): void
    {
        $this->requireRole('EDITOR');
        $this->requirePost();
        $this->csrfOrDie();

        (new BlogCommentModel())->setStatus((int) $id, 'spam');
        $this->auditModel->log($this->currentUser->id, 'MARK_SPAM_COMMENT', 'blog_comments', (int) $id);
        $this->invalidateFrontendCache();

        header('Location: ' . URLROOT . '/admin/blog/comments?success=spam');
        exit;
    }

    /** POST /admin/blog/comments/unspam/:id — restaura a pending */
    public function unspamComment($id): void
    {
        $this->requireRole('EDITOR');
        $this->requirePost();
        $this->csrfOrDie();

        (new BlogCommentModel())->setStatus((int) $id, 'pending');
        $this->auditModel->log($this->currentUser->id, 'UNSPAM_COMMENT', 'blog_comments', (int) $id);

        header('Location: ' . URLROOT . '/admin/blog/comments?tab=spam&success=unspammed');
        exit;
    }

    /**
     * POST /admin/blog/comments/delete/:id — permanent delete.
     * Requires CLIENT_ADMIN (Q5: stronger than approve/spam).
     */
    public function deleteComment($id): void
    {
        $this->requireRole('CLIENT_ADMIN');
        $this->requirePost();
        $this->csrfOrDie();

        (new BlogCommentModel())->permanentDelete((int) $id);
        $this->auditModel->log($this->currentUser->id, 'DELETE_COMMENT', 'blog_comments', (int) $id);
        $this->invalidateFrontendCache();

        header('Location: ' . URLROOT . '/admin/blog/comments?success=deleted');
        exit;
    }

    /**
     * POST /admin/blog/comments/bulk
     * Body: action=approve|spam|pending|delete, ids[]=…
     */
    public function bulkComments(): void
    {
        $this->requireRole('EDITOR');
        $this->requirePost();
        $this->csrfOrDie();

        $action = (string) ($_POST['action'] ?? '');
        $ids    = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        if (!$ids || !in_array($action, ['approve', 'spam', 'pending', 'delete'], true)) {
            header('Location: ' . URLROOT . '/admin/blog/comments');
            exit;
        }

        $cm = new BlogCommentModel();
        $result = 0;
        switch ($action) {
            case 'approve':
                $result = $cm->bulkSetStatus($ids, 'approved');
                if ($result > 0) {
                    $this->auditModel->log($this->currentUser->id, 'BULK_APPROVE_COMMENTS', 'blog_comments', null, ['count' => $result]);
                }
                break;
            case 'spam':
                $result = $cm->bulkSetStatus($ids, 'spam');
                if ($result > 0) {
                    $this->auditModel->log($this->currentUser->id, 'BULK_SPAM_COMMENTS', 'blog_comments', null, ['count' => $result]);
                }
                break;
            case 'pending':
                $result = $cm->bulkSetStatus($ids, 'pending');
                break;
            case 'delete':
                $this->requireRole('CLIENT_ADMIN');
                $result = $cm->bulkPermanentDelete($ids);
                if ($result > 0) {
                    $this->auditModel->log($this->currentUser->id, 'BULK_DELETE_COMMENTS', 'blog_comments', null, ['count' => $result]);
                }
                break;
        }

        $tab = (string) ($_POST['return_tab'] ?? 'pending');

        // bulkSetStatus / bulkPermanentDelete return -1 when the underlying
        // execute() failed (PDOException swallowed by Database wrapper).
        // Surface that to the editor instead of pretending success.
        if ($result < 0) {
            error_log(sprintf(
                '[blog.comments] bulk %s failed action=%s ids_count=%d',
                'execute', $action, count($ids)
            ));
            header('Location: ' . URLROOT . '/admin/blog/comments?tab=' . urlencode($tab) . '&error=bulk_failed');
            exit;
        }

        $this->invalidateFrontendCache();
        header('Location: ' . URLROOT . '/admin/blog/comments?tab=' . urlencode($tab) . '&success=bulk_' . $action);
        exit;
    }

    // --- CATEGORÍAS ---

    public function categories()
    {
        $editCategory = null;
        $seo = null;

        // Edit mode: ?edit=ID loads the category form pre-filled + SEO panel.
        if (!empty($_GET['edit'])) {
            $editId = (int) $_GET['edit'];
            $editCategory = $this->categoryModel->getById($editId);
            if ($editCategory) {
                $seo = (new \App\Models\SeoMetaModel())->get('category', $editId);
            }
        }

        $this->twig('admin/blog/categories', $this->adminLayoutData([
            'active_key'    => 'blog.categories',
            'title'         => __('categories_blog_title'),
            'categories'    => $this->categoryModel->getAll() ?: [],
            'editCategory'  => $editCategory,
            'seo'           => $seo,
            'default_meta_description' => (($siteSeo = (new \App\Models\SettingsModel())->get('seo'))->meta_description ?? '') ?: ($siteSeo->meta_desc ?? ''),
            'default_og_image' => $this->defaultOgImage(),
        ]));
    }

    public function saveCategory()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name = trim($_POST['name']);
            $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name)));
            $parent_id = !empty($_POST['parent_id']) ? $_POST['parent_id'] : null;

            if (!empty($_POST['id'])) {
                $catId = (int) $_POST['id'];
                $this->categoryModel->update($catId, $name, $slug, $parent_id);
            } else {
                $this->categoryModel->create($name, $slug, $parent_id);
                $catId = (int) \App\Core\Database::getInstance()->lastInsertId();
            }

            // Persist SEO metadata for this category (uses the polymorphic
            // seo_meta table with entity_type = 'category').
            (new \App\Models\SeoMetaModel())->save(
                'category', $catId,
                \App\Models\SeoMetaModel::fromPost($_POST)
            );

            header('Location: ' . URLROOT . '/admin/blog/categories?success=1');
            exit;
        }
    }

    public function deleteCategory($id)
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->categoryModel->delete($id);
            header('Location: ' . URLROOT . '/admin/blog/categories?success=1');
            exit;
        }
    }

    // --- DISEÑO DEL BLOG ---

    public function design()
    {
        $settingsModel = new \App\Models\SettingsModel();
        $raw           = $settingsModel->get('blog_settings');
        $blogSettings  = is_object($raw) ? $raw : (object) (is_array($raw) ? $raw : []);

        $headerRaw    = (array) ($blogSettings->header ?? []);
        $headerSan    = \App\Core\BlogHeaderPresenter::sanitize($headerRaw);

        // Resolve current image (if any) so the picker preview can render.
        $currentImage = null;
        if (!empty($headerSan['image_media_id'])) {
            $currentImage = $this->mediaModel->findById((int) $headerSan['image_media_id']);
        }

        // Comments settings (sanitized shape — fills defaults).
        $cs = $this->sanitizeCommentsSettings($blogSettings->comments ?? null);

        $this->twig('admin/blog/design', $this->adminLayoutData([
            'active_key'        => 'blog.design',
            'title'             => 'Diseño de Blog',
            'blog_settings'     => $blogSettings,
            'header'            => $headerSan,
            'header_defaults'   => \App\Core\BlogHeaderPresenter::DEFAULTS,
            'header_image'      => $currentImage,
            'media_images'      => $this->mediaModel->getAll(null, 'image') ?: [],
            'comments_settings' => $cs,
        ]));
    }

    /**
     * Coerce raw POST/stored input into a complete, valid comments-settings
     * shape. Centralized so design() (reads), saveDesign() (writes) and the
     * frontend can rely on the same structure.
     */
    private function sanitizeCommentsSettings($input): array
    {
        $in = is_object($input) ? (array) $input : (is_array($input) ? $input : []);

        $close = (int) ($in['close_after_days'] ?? 90);
        if ($close < 0) $close = 0;
        if ($close > 3650) $close = 3650;

        // Spam keywords: accept array OR newline/comma-separated string.
        $raw = $in['spam_keywords'] ?? [];
        if (is_string($raw)) {
            $raw = preg_split('/[\r\n,]+/', $raw) ?: [];
        } elseif (!is_array($raw)) {
            $raw = [];
        }
        $keywords = [];
        foreach ($raw as $k) {
            $k = trim((string) $k);
            if ($k !== '' && mb_strlen($k) <= 60) $keywords[] = mb_strtolower($k);
            if (count($keywords) >= 50) break;     // hard cap
        }
        $keywords = array_values(array_unique($keywords));

        // Max URLs configurable: -1 = sin límite; 0 = sin enlaces permitidos;
        // 1..10 = hasta N enlaces. Default 2 mantiene compatibilidad.
        $maxUrls = array_key_exists('max_urls', $in) ? (int) $in['max_urls'] : 2;
        if ($maxUrls < -1) $maxUrls = -1;
        if ($maxUrls > 10) $maxUrls = 10;

        return [
            'global_enabled'              => !empty($in['global_enabled']),
            'gravatar_enabled'            => !empty($in['gravatar_enabled']),
            'close_after_days'            => $close,
            'notify_admin'                => !empty($in['notify_admin']),
            'notify_commenter_on_approve' => !empty($in['notify_commenter_on_approve']),
            'spam_keywords'               => $keywords,
            // ── Defensas nuevas ──
            'max_urls'                    => $maxUrls,
            'auto_approve_established'    => !empty($in['auto_approve_established']),
            'math_captcha_enabled'        => !empty($in['math_captcha_enabled']),
        ];
    }

    public function saveDesign()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;

        if (function_exists('csrf_check') && !csrf_check($_POST['csrf_token'] ?? '')) {
            http_response_code(403);
            die('CSRF inválido.');
        }

        $allowedLayouts = ['grid', 'list', 'masonry'];
        $layout = (string) ($_POST['layout'] ?? 'grid');
        if (!in_array($layout, $allowedLayouts, true)) $layout = 'grid';

        // Preserve any unknown keys an editor may have added in the past
        // (forward-compat) by merging onto the existing settings shape.
        $settingsModel = new \App\Models\SettingsModel();
        $existingRaw   = $settingsModel->get('blog_settings');
        $existing      = is_array($existingRaw) ? $existingRaw
                       : (is_object($existingRaw) ? (array) $existingRaw : []);

        $existing['layout']   = $layout;
        $existing['header']   = \App\Core\BlogHeaderPresenter::sanitize($_POST['header'] ?? []);

        // BUG FIX: preserve previous comments settings when the editor saves
        // the design form without opening the "Comentarios" tab. Unchecked
        // checkboxes don't POST any value, so a missing $_POST['comments']
        // would otherwise reset everything to defaults (global=false → all
        // comments hidden). We require an explicit sentinel field to confirm
        // the comments panel was actually present in the submitted form.
        if (isset($_POST['comments']) && !empty($_POST['comments']['present'])) {
            $existing['comments'] = $this->sanitizeCommentsSettings($_POST['comments']);
        } else {
            $existing['comments'] = isset($existing['comments'])
                ? $this->sanitizeCommentsSettings($existing['comments'])
                : $this->sanitizeCommentsSettings([]);
        }

        $settingsModel->set('blog_settings', $existing);

        $this->auditModel->log($this->currentUser->id, 'UPDATE_BLOG_DESIGN', 'blog', null, [
            'layout' => $layout, 'header_bg_type' => $existing['header']['bg_type'],
        ]);

        // Sidebar widgets and any other cached blog data must refresh.
        try { (new \App\Core\CacheService())->clearAll(); } catch (\Throwable $e) {}

        header('Location: ' . URLROOT . '/admin/blog/design?success=1');
        exit;
    }
}
