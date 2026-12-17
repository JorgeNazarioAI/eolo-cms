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
namespace App\Controllers;

use App\Core\CacheService;
use App\Core\Controller;
use App\Core\PageCompositionPresenter;
use App\Models\PageModel;
use App\Models\PageCategoryModel;
use App\Models\UserModel;

class PageController extends Controller
{
    private PageModel $pageModel;
    private CacheService $cacheService;
    private PageCompositionPresenter $presenter;
    private PageCategoryModel $categoryModel;

    public function __construct()
    {
        $this->pageModel     = new PageModel();
        $this->cacheService  = new CacheService();
        $this->presenter     = new PageCompositionPresenter();
        $this->categoryModel = new PageCategoryModel();
    }

    /**
     * Public listing of pages assigned to a category.
     * Route: /paginas/categoria/:slug
     */
    public function byCategory($slug = '')
    {
        $cat = $this->categoryModel->findBySlug((string) $slug);
        if (!$cat) {
            http_response_code(404);
            $this->twig('errors/404', $this->frontendLayoutData([
                'title'       => '404 - No Encontrado',
                'meta_robots' => 'noindex, follow',
            ]));
            return;
        }

        $pages = $this->pageModel->getPublishedByCategory((int) $cat->id);
        foreach ($pages as $p) {
            $p->created_at_fmt = $p->created_at ? date('d/m/Y', strtotime($p->created_at)) : '';
        }

        // Per-category SEO overrides from the seo_meta table.
        $seo = (new \App\Models\SeoMetaModel())->get('page_category', (int) $cat->id);

        $data = $this->frontendLayoutData(array_merge([
            'title'            => ($seo->meta_title ?? null) ?: ('Categoría: ' . $cat->name . ' | ' . SITENAME),
            'meta_description' => $seo->meta_description ?? null,
            'category'         => $cat,
            'pages'            => $pages,
        ], \App\Models\SeoMetaModel::toHead($seo, true)));

        $this->twig('pages/category', $data);
    }

    /**
     * Show a dynamic page based on its slug.
     */
    public function show($slug = 'inicio')
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $useCache = (defined('APP_DEBUG') && !APP_DEBUG) && CacheService::canSharePage($method);
        $cacheKey  = 'page_' . $slug;

        if ($useCache) {
            $cached = $this->cacheService->getPage($cacheKey);
            if ($cached !== false) {
                header('X-Cache: HIT');
                echo $cached;
                return;
            }
        }

        $page = $this->pageModel->getBySlug($slug);
        if (!$page) {
            http_response_code(404);
            // Record the broken path so the admin can review and redirect it.
            try {
                if ($slug !== '' && mb_strlen($slug) <= 255) {
                    (new \App\Models\Seo404Model())->log('/' . ltrim($slug, '/'), $_SERVER['HTTP_REFERER'] ?? null);
                }
            } catch (\Throwable $e) {
                // Logging is best-effort; never let it turn a 404 into a 500.
            }
            $this->twig('errors/404', $this->frontendLayoutData([
                'title'       => '404 - No Encontrado',
                'meta_robots' => 'noindex, follow',
            ]));
            return;
        }

        // Batch-load media + precompute everything Twig needs.
        $sections = $this->presenter->present(
            $this->pageModel->getSections($page->id, false) ?: []
        );

        // Per-page SEO metadata. seo_meta is the source of truth for title and
        // description (useBasic=true); the page title is only a fallback when
        // seo_meta has no value. The pages.meta_* columns remain mirrored for
        // safety but no longer drive the public head.
        $seo = (new \App\Models\SeoMetaModel())->get('page', (int) $page->id);

        // Categories assigned to this page (shown as links to their listing).
        $categories = $this->pageModel->getPageCategories([(int) $page->id])[(int) $page->id] ?? [];

        $data = $this->frontendLayoutData(array_merge([
            'title'    => $page->meta_title ?: $page->title,
            'meta_description' => $page->meta_desc ?? null,
            'page'     => $page,
            'sections' => $sections,
            'categories' => $categories,
            'schema_entity_jsonld' => !empty($seo->schema_json) ? str_replace('</', '<\/', $seo->schema_json) : null,
        ], \App\Models\SeoMetaModel::toHead($seo, true)));

        $content = $this->renderPartial('pages/dynamic', $data);
        // Both the presenter (custom forms) and Twig (contact forms) can
        // start a session while building the response. Check after both.
        if ($useCache && CacheService::canSharePage($method)) {
            $this->cacheService->setPage($cacheKey, $content);
            header('X-Cache: MISS');
        }
        echo $content;
    }

    /**
     * Authenticated, uncached preview of a page in any editorial status.
     * Draft content is never exposed through the public slug route.
     */
    public function preview($id = 0)
    {
        \App\Core\Session::ensureStarted();
        $user = !empty($_SESSION['user_id']) ? (new UserModel())->findById((int) $_SESSION['user_id']) : null;
        if (!$user || ($user->status ?? '') !== 'ACTIVE' || !in_array((string) $user->role, ['SUPER_ADMIN', 'CLIENT_ADMIN', 'EDITOR'], true)) {
            http_response_code(404);
            echo 'Not Found';
            return;
        }

        $page = $this->pageModel->findById((int) $id);
        if (!$page) {
            http_response_code(404);
            echo 'Not Found';
            return;
        }

        header('Cache-Control: private, no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        $revisions = new \App\Services\PageRevisionService();
        $draft = $revisions->working((int) $page->id);
        $page = (object) $draft['page'];
        $sections = $this->presenter->present($revisions->sectionObjects($draft, false, false), true);
        $seo = (object) ($draft['seo'] ?? []);
        $categoryIds = $draft['category_ids'] ?? [];
        $categories = array_values(array_filter((new PageCategoryModel())->getAll(),
            static fn ($category) => in_array((int) $category->id, $categoryIds, true)));

        $data = array_merge(\App\Models\SeoMetaModel::toHead($seo, true), [
            'title' => $page->meta_title ?: $page->title,
            'meta_description' => $page->meta_desc ?? null,
            'meta_robots' => 'noindex, nofollow',
            'canonical_url' => URLROOT . '/admin/pages/edit/' . (int) $page->id,
            'page' => $page,
            'sections' => $sections,
            'categories' => $categories,
            'preview_mode' => true,
            'preview_embed' => ($_GET['embed'] ?? '') === '1',
            'schema_entity_jsonld' => !empty($seo->schema_json) ? str_replace('</', '<\\/', $seo->schema_json) : null,
        ]);
        $this->twig('pages/dynamic', $this->frontendLayoutData($data));
    }
}
