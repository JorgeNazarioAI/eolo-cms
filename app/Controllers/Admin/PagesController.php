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

use App\Models\PageModel;
use App\Models\PageCategoryModel;
use App\Models\RedirectModel;
use App\Services\SectionEditInput;
use App\Services\SectionEditService;

class PagesController extends BaseAdminController
{
    private $pageModel;
    private $mediaModel;
    private $categoryModel;

    public function __construct()
    {
        parent::__construct();
        $this->pageModel = new PageModel();
        $this->mediaModel = new \App\Models\MediaModel();
        $this->categoryModel = new PageCategoryModel();
    }

    public function index()
    {
        $pages = $this->pageModel->getAll() ?: [];
        foreach ($pages as $p) {
            $p->created_at_fmt = $p->created_at ? date('d/m/Y', strtotime($p->created_at)) : '';
            $p->public_path = PageModel::publicPath($p->slug);
        }

        $this->twig('admin/pages/index', $this->adminLayoutData([
            'active_key' => 'pages',
            'title'      => 'Páginas',
            'pages'      => $pages,
        ]));
    }

    public function preview($id): void
    {
        $this->requireRole('EDITOR');
        (new \App\Controllers\PageController())->preview($id);
    }

    public function create()
    {
        $this->requireRole('EDITOR');
        $data = [];
        $errors = [];
        $categories = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // Meta title/description now live in the unified SEO panel
            // (seo_meta is the source of truth). We still mirror them into the
            // pages columns as a safety net. Fall back to the legacy field
            // names for any older form still posting them.
            $data = [
                'title' => trim(is_string($_POST['title'] ?? null) ? $_POST['title'] : ''),
                'slug' => trim(is_string($_POST['slug'] ?? null) ? $_POST['slug'] : ''),
                'layout' => ($_POST['layout'] ?? '') === 'full-width' ? 'full-width' : 'default',
                'meta_title' => trim((string) ($_POST['seo_meta_title'] ?? $_POST['meta_title'] ?? '')),
                'meta_desc' => trim((string) ($_POST['seo_meta_description'] ?? $_POST['meta_desc'] ?? ''))
            ];

            $categories = array_map('intval', (array) ($_POST['categories'] ?? []));
            if ($data['title'] === '' || mb_strlen($data['title']) > 200) {
                $errors['title'] = 'Escribe un título de entre 1 y 200 caracteres.';
            }
            $slug = (new \App\Core\SlugValidator())->check($data['slug'], 'page');
            if (!$slug['available'] || $slug['slug'] === '' || strlen($slug['slug']) > 200) {
                $errors['slug'] = 'Elige una URL disponible de hasta 200 caracteres.';
            }
        }

        if ($data && !$errors) {
            $pdo = \App\Core\Database::getInstance()->getPdo();
            try {
                $pdo->beginTransaction();
                $lastId = (int) $this->pageModel->create($data);
                if (!$lastId) throw new \RuntimeException('Could not create page.');
                $page = $this->pageModel->findById($lastId);
                if (!$page) throw new \RuntimeException('Could not load newly created page.');
                $data['slug'] = $page->slug;
                $data['status'] = $page->status;
                // Persist the advanced SEO layer for the new page.
                if (!(new \App\Models\SeoMetaModel())->save('page', $lastId, \App\Models\SeoMetaModel::fromPost($_POST))) {
                    throw new \RuntimeException('Could not create page metadata.');
                }

                // Persist selected page categories.
                $this->pageModel->savePageCategories($lastId, $categories);

                // Sync with Menu
                $menuModel = new \App\Models\MenuModel();
                if (!$menuModel->create([
                    'label' => mb_substr($data['title'], 0, 100),
                    'url' => PageModel::publicPath($data['slug']),
                    'sort_order' => 99,
                    'is_active' => ($data['status'] === 'PUBLISHED'),
                    'page_id' => $lastId
                ])) throw new \RuntimeException('Could not create the linked menu item.');
                $pdo->commit();
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                app_log('[pages] create failed: ' . $e->getMessage());
                $errors['save'] = 'No se pudo crear la página. Revisa los datos y vuelve a intentarlo.';
            }
            if (!$errors) {
                (new \App\Core\CacheService())->clearAll();
                $this->pageSaved($lastId, 'create', $data);
                $this->auditModel->log($this->currentUser->id, 'CREATE', 'pages', $lastId, $data);
                header('Location: ' . URLROOT . '/admin/pages/edit/' . $lastId);
                exit;
            }
        }

        if ($errors) http_response_code(isset($errors['save']) ? 500 : 422);
        $this->twig('admin/pages/create', $this->adminLayoutData([
            'active_key'        => 'pages',
            'title'             => 'Crear Página',
            'categories_tree'   => $this->categoryModel->getTree(),
            'page_category_ids' => $categories,
            'form_values'       => $data,
            'form_errors'       => $errors,
        ]));
    }

    public function edit($id)
    {
        $page = $this->pageModel->findById($id);

        if (!$page) {
            header('Location: ' . URLROOT . '/admin/pages');
            exit;
        }

        $revisions = $this->revisionService();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->requireRole('EDITOR');
            $result = $revisions->mutateWorking((int) $id, (int) $this->currentUser->id, $this->expectedVersion(),
                function (array &$draft) use ($id) {
                    $title = trim((string) ($_POST['title'] ?? ''));
                    $layout = (string) ($_POST['layout'] ?? 'default');
                    $slug = (new \App\Core\SlugValidator())->check((string) ($_POST['slug'] ?? ''), 'page', (int) $id);
                    if (!$slug['available'] || strlen($slug['slug']) > 200) {
                        throw new \DomainException('Elige un slug disponible.');
                    }
                    if ($title === '' || mb_strlen($title) > 200 || !in_array($layout, ['default', 'full-width'], true)) {
                        throw new \DomainException('Revisa el título y el layout.');
                    }
                    $dates = [];
                    foreach (['publish_at', 'unpublish_at'] as $key) {
                        $value = (string) ($_POST[$key] ?? '');
                        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
                        if ($value !== '' && (!$date || $date->format('Y-m-d\TH:i') !== $value)) {
                            throw new \DomainException('Revisa las fechas de publicación.');
                        }
                        $dates[$key] = $date ? $date->format('Y-m-d H:i:s') : null;
                    }
                    if ($dates['publish_at'] && $dates['unpublish_at'] && $dates['publish_at'] >= $dates['unpublish_at']) {
                        throw new \DomainException('La expiración debe ser posterior a la publicación.');
                    }
                    $seo = \App\Models\SeoMetaModel::fromPost($_POST);
                    $draft['page'] = array_replace($draft['page'], $dates, [
                        'title' => $title, 'slug' => $slug['slug'], 'layout' => $layout,
                        'meta_title' => $seo['meta_title'], 'meta_desc' => $seo['meta_description'],
                    ]);
                    $draft['seo'] = $seo;
                    $available = array_map(static fn ($c) => (int) $c->id, $this->categoryModel->getAll());
                    $draft['category_ids'] = array_values(array_intersect($available, array_map('intval', (array) ($_POST['categories'] ?? []))));
                    $this->revisionService()->clearAutosave((int) $id, (int) $this->currentUser->id, (int) ($_POST['autosave_version'] ?? 0));
                    return $slug['slug'];
                }, 'manual');
            if ($result['ok']) $this->auditModel->log($this->currentUser->id, 'SAVE_PAGE_DRAFT', 'pages', $id);
            $this->sectionReply((int) $id, $result, ['message' => 'Borrador guardado.', 'slug' => $result['value'] ?? null]);
        }

        $savedWorking = $revisions->savedWorking((int) $id);
        $working = $savedWorking ?? $revisions->capture((int) $id);
        $page = (object) array_replace($working['page'], ['edit_version' => $page->edit_version, 'status' => $page->status]);
        $rawSections = $revisions->sectionObjects($working);
        $rawDeletedSections = $revisions->sectionObjects($working, true);
        $media              = $this->mediaModel->forSections($rawSections);
        $videos             = array_filter($media, static fn ($file) => $file->kind === 'video');

        $presenter = new \App\Core\PageBuilderPresenter();
        $sections  = $presenter->presentTree($rawSections, $media);
        $compositionTargets = [];
        foreach ($sections as $item) {
            if (($item['type'] ?? '') !== \App\Core\PageCompositionContract::ROW_TYPE) continue;
            $compositionTargets[] = [
                'id' => (int) $item['id'],
                'label' => 'Fila ' . ((int) $item['index'] + 1),
                'columns' => (int) ($item['composition_settings']['columns'] ?? 2),
            ];
        }

        $deletedSections = array_map(static function ($d) {
            return [
                'id'              => (int) $d->id,
                'display_label'   => \App\Core\PageBuilderPresenter::sectionLabel($d->type, (object) $d->content),
                'deleted_at_fmt'  => $d->deleted_at ? date('d/m/Y H:i', strtotime($d->deleted_at)) : '',
            ];
        }, $rawDeletedSections);

        // Page status presentation.
        $statusColors = ['DRAFT' => '#94a3b8', 'PUBLISHED' => '#10b981', 'SCHEDULED' => '#f59e0b', 'EXPIRED' => '#ef4444'];
        $statusLabels = ['DRAFT' => 'Borrador',  'PUBLISHED' => 'Publicado', 'SCHEDULED' => 'Programado', 'EXPIRED' => 'Expirado'];
        $page->status_color      = $statusColors[$page->status] ?? '#94a3b8';
        $page->status_label      = $statusLabels[$page->status] ?? $page->status;
        $page->publish_at_input  = $page->publish_at   ? date('Y-m-d\TH:i', strtotime($page->publish_at))   : '';
        $page->unpublish_at_input = $page->unpublish_at ? date('Y-m-d\TH:i', strtotime($page->unpublish_at)) : '';

        // Lightweight list for the custom_form section picker: id + title +
        // field count. We never load fields here — that happens in the
        // SectionPresenter when the page is rendered.
        try {
            $available_forms = (new \App\Models\FormModel())->listForms();
        } catch (\Throwable $e) {
            $available_forms = [];
        }

        $pageCategoryIds = $working['category_ids'];
        $autosave = $revisions->getAutosave((int) $id, (int) $this->currentUser->id);

        $this->twig('admin/pages/edit', $this->adminLayoutData([
            'active_key'        => 'pages',
            'title'             => 'Editar Página',
            'page'              => $page,
            'builder_status'    => $savedWorking !== null || $page->status === 'DRAFT' ? 'draft' : strtolower($page->status),
            'seo'               => (object) ($working['seo'] ?? []),
            'categories_tree'   => $this->categoryModel->getTree(),
            'page_category_ids' => $pageCategoryIds,
            'sections'         => $sections,
            'composition_targets' => $compositionTargets,
            'composition_ready' => \App\Services\PageCompositionSchema::installed(\App\Core\Database::getInstance()->getPdo()),
            'composition_history' => (new \App\Services\PageCompositionHistoryService())->availability((int) $id),
            'composition_templates' => \App\Services\PageCompositionSchema::installed(\App\Core\Database::getInstance()->getPdo())
                ? (new \App\Services\PageCompositionTemplateService())->list() : [],
            'deleted_sections' => $deletedSections,
            'media'            => $media,
            'videos'           => $videos,
            'section_types'    => array_values(\App\Core\SectionSchema::definitions()),
            'available_forms'  => $available_forms,
            'reusable_blocks'  => (new \App\Models\ReusableSectionModel())->getAll(),
            'allowed_fonts'    => \App\Core\BrandingPresenter::ALLOWED_FONTS,
            'custom_fonts'     => \App\Core\BrandingPresenter::loadCustomFonts(new \App\Models\SettingsModel()),
            'autosave'         => $autosave,
            'default_meta_description' => (($siteSeo = (new \App\Models\SettingsModel())->get('seo'))->meta_description ?? '') ?: ($siteSeo->meta_desc ?? ''),
            'default_og_image' => $this->defaultOgImage(),
        ]));
    }

    /** Save an editor draft outside the published pages row. */
    public function autosave($id)
    {
        $this->requireRole('EDITOR');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['status' => 'error', 'message' => 'Método no permitido.'], 405);
        $page = $this->pageModel->findById((int) $id);
        if (!$page) $this->json(['status' => 'error', 'message' => 'Página no encontrada.'], 404);
        $base = (int) ($_POST['edit_version'] ?? 0);
        $expected = (int) ($_POST['autosave_version'] ?? 0);
        $payload = [];
        $payload['pending_form'] = [
            'title' => trim((string) ($_POST['title'] ?? '')),
            'slug' => trim((string) ($_POST['slug'] ?? '')),
            'layout' => trim((string) ($_POST['layout'] ?? 'default')),
            'publish_at' => $_POST['publish_at'] ?? null,
            'unpublish_at' => $_POST['unpublish_at'] ?? null,
            'categories' => array_values(array_map('intval', (array) ($_POST['categories'] ?? []))),
            'seo' => \App\Models\SeoMetaModel::fromPost($_POST),
        ];
        $result = (new \App\Services\PageRevisionService())->saveAutosave((int) $id, (int) $this->currentUser->id, $base, $expected, $payload);
        if (!$result['ok']) $this->saveError($result);
        $this->json(['status' => 'success', 'message' => 'Autoguardado privado confirmado.', 'version' => $result['version'], 'autosave_version' => $result['save_version']]);
    }

    private function saveError(array $result): void
    {
        if (!empty($result['conflict'])) {
            $this->json(['status' => 'conflict', 'message' => 'Otra pestaña o usuario guardó cambios. Tu edición sigue aquí; cópiala antes de recargar para comparar.', 'version' => $result['version'] ?? null], 409);
        }
        $this->json(['status' => 'error', 'message' => $result['message'] ?? 'No se pudo guardar. Tus cambios siguen en el editor.'], $result['code'] ?? 500);
    }

    public function revisions($id)
    {
        $this->requireRole('EDITOR');
        $this->json(['status' => 'success', 'revisions' => (new \App\Services\PageRevisionService())->list((int) $id)]);
    }

    public function restoreRevision($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $pageId = (int) ($_POST['page_id'] ?? 0);
        $result = $this->revisionService()->restoreRevision((int) $id, $pageId, (int) $this->currentUser->id, $this->expectedVersion());
        if ($result['ok']) $this->auditModel->log($this->currentUser->id, 'RESTORE_PAGE_DRAFT', 'pages', $pageId);
        $this->sectionReply($pageId, $result, ['message' => 'Revisión restaurada en el borrador.']);
    }

    public function trash()
    {
        $this->requireRole('EDITOR');
        $pages = $this->pageModel->getAll(true) ?: [];
        foreach ($pages as $p) {
            $p->deleted_at_fmt = $p->deleted_at ? date('d/m/Y H:i', strtotime($p->deleted_at)) : '';
        }

        $this->twig('admin/pages/trash', $this->adminLayoutData([
            'active_key' => 'pages',
            'title'      => 'Papelera',
            'pages'      => $pages,
            'section_trash_pages' => $this->revisionService()->sectionTrashPages(),
        ]));
    }

    public function delete($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        if ($this->pageModel->delete($id)) {
            $this->auditModel->log($this->currentUser->id, 'DELETE', 'pages', $id);
            header('Location: ' . URLROOT . '/admin/pages');
            exit;
        }
        header('Location: ' . URLROOT . '/admin/pages?error=page_change_failed');
        exit;
    }

    public function restore($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        if ($this->pageModel->restore($id)) {
            $this->auditModel->log($this->currentUser->id, 'RESTORE', 'pages', $id);
            header('Location: ' . URLROOT . '/admin/pages');
            exit;
        }
        header('Location: ' . URLROOT . '/admin/pages/trash?error=page_change_failed');
        exit;
    }

    public function deletePermanent($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        if ($this->pageModel->permanentDelete($id)) {
            $this->auditModel->log($this->currentUser->id, 'PERMANENT_DELETE', 'pages', $id);
            header('Location: ' . URLROOT . '/admin/pages/trash');
            exit;
        }
        header('Location: ' . URLROOT . '/admin/pages/trash?error=page_change_failed');
        exit;
    }

    /** Duplicate a page (cloned sections inside; lands as DRAFT). */
    public function duplicate($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');

        $newId = $this->pageModel->duplicate((int) $id);
        if (!$newId) {
            header('Location: ' . URLROOT . '/admin/pages?error=duplicate_failed');
            exit;
        }

        $this->auditModel->log(
            $this->currentUser->id, 'DUPLICATE', 'pages', $newId,
            json_encode(['source_id' => (int) $id])
        );

        // Land on the page edit screen so the user can adjust the clone right away.
        header('Location: ' . URLROOT . '/admin/pages/edit/' . $newId);
        exit;
    }

    /**
     * Bulk handler for pages.
     *   POST /admin/pages/bulk  csrf_token, action=trash|restore|delete|duplicate, ids[]=…
     */
    public function bulk()
    {
        $this->requirePost();
        $this->requireRole('EDITOR');

        $action = (string) ($_POST['action'] ?? '');
        $ids    = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        if (!$ids || !in_array($action, ['trash', 'restore', 'delete', 'duplicate'], true)) {
            header('Location: ' . URLROOT . '/admin/pages');
            exit;
        }

        $tabReturn = in_array($action, ['restore', 'delete'], true) ? '/trash' : '';
        $failed = false;

        foreach ($ids as $id) {
            switch ($action) {
                case 'trash':
                    if (!$this->pageModel->delete($id)) {
                        $failed = true;
                        break;
                    }
                    $this->auditModel->log($this->currentUser->id, 'DELETE', 'pages', $id);
                    break;
                case 'restore':
                    if (!$this->pageModel->restore($id)) {
                        $failed = true;
                        break;
                    }
                    $this->auditModel->log($this->currentUser->id, 'RESTORE', 'pages', $id);
                    break;
                case 'delete':
                    if (!$this->pageModel->permanentDelete($id)) {
                        $failed = true;
                        break;
                    }
                    $this->auditModel->log($this->currentUser->id, 'PERMANENT_DELETE', 'pages', $id);
                    break;
                case 'duplicate':
                    $newId = $this->pageModel->duplicate($id);
                    if ($newId) {
                        $this->auditModel->log(
                            $this->currentUser->id, 'DUPLICATE', 'pages', $newId,
                            json_encode(['source_id' => $id])
                        );
                    } else $failed = true;
                    break;
            }
        }

        header('Location: ' . URLROOT . '/admin/pages' . $tabReturn
            . ($failed ? '?error=page_change_failed' : '?success=bulk_' . $action));
        exit;
    }

    public function reorderPages()
    {
        $this->requireRole('EDITOR');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $order = $_POST['order'] ?? [];
            if (!empty($order)) {
                $this->pageModel->reorderPages($order);
                
                $this->auditModel->log(
                    $this->currentUser->id, 
                    'REORDER', 
                    'pages', 
                    null, 
                    json_encode(['ordered_ids' => $order])
                );
                
                $this->json(['status' => 'success', 'message' => 'Orden de páginas actualizado con éxito.']);
            } else {
                $this->json(['status' => 'error', 'message' => 'No se proporcionó un orden de páginas válido.'], 400);
            }
            exit;
        }
    }

    /* Section Handlers */

    private function revisionService(): \App\Services\PageRevisionService
    {
        return new \App\Services\PageRevisionService();
    }

    private function expectedVersion(): int
    {
        return (int) ($_POST['edit_version'] ?? 0);
    }

    private function writeSections(int $pageId, callable $write): array
    {
        return (new \App\Services\PageCompositionHistoryService())->mutate($pageId, (int) $this->currentUser->id, $this->expectedVersion(), $write);
    }

    private function sectionReply(int $pageId, array $result, array $payload = []): void
    {
        $this->sectionWriteReply(
            $pageId,
            $result['ok'] ? $result['version'] : null,
            $result['conflict'] ?? false,
            $result['message'] ?? null,
            $result['code'] ?? 500,
            $payload,
        );
    }

    private function sectionWriteReply(
        int $pageId,
        ?int $version,
        bool $conflict,
        ?string $error,
        int $errorCode,
        array $payload,
    ): void {
        if ($version === null) {
            if ($this->wantsJson()) {
                $this->saveError(['conflict' => $conflict, 'message' => $error, 'code' => $errorCode]);
            }
            $this->respond([], 'admin/pages/edit/' . $pageId . '?error=' . ($conflict ? 'conflict' : 'save_failed'));
        }
        $this->respond(['status' => 'success', 'version' => $version] + $payload, 'admin/pages/edit/' . $pageId);
    }

    private function sectionPage(int $id): int
    {
        return (int) ($_POST['page_id'] ?? $_GET['page_id'] ?? ($this->pageModel->getSectionById($id)->page_id ?? 0));
    }

    private function sectionInDraft(array $draft, int $id): int
    {
        foreach ($draft['sections'] ?? [] as $key => $row) {
            if ((int) $row['id'] === $id) return $key;
        }
        throw new \DomainException('La sección no existe en esta versión de trabajo.');
    }

    private function appendDraftSection(array &$draft, array $row): int
    {
        $min = min(0, (int) ($draft['last_section_id'] ?? 0));
        $maxOrder = -1;
        foreach ($draft['sections'] as $section) {
            $min = min($min, (int) $section['id']);
            $maxOrder = max($maxOrder, (int) $section['sort_order']);
        }
        $row['id'] = $draft['last_section_id'] = $min - 1;
        $row['sort_order'] = $maxOrder + 1;
        $draft['sections'][] = $row;
        return $row['id'];
    }

    private function insertDraftSection(array &$draft, array $row): int
    {
        $after = $_POST['after_id'] ?? '';
        if ($after === '') return $this->appendDraftSection($draft, $row);
        $anchor = filter_var($after, FILTER_VALIDATE_INT);
        if ($anchor === false) throw new \DomainException('La posición de inserción no es válida.');

        $rows = $this->revisionService()->sectionObjects($draft);
        $ids = array_map(static fn ($section) => (int) $section->id, $rows);
        $index = array_search($anchor, $ids, true);
        if ($index === false) throw new \DomainException('La sección de referencia ya no está en el borrador.');

        $id = $this->appendDraftSection($draft, $row);
        array_splice($ids, $index + 1, 0, [$id]);
        $positions = array_flip($ids);
        foreach ($draft['sections'] as &$section) {
            if (isset($positions[$section['id']])) $section['sort_order'] = $positions[$section['id']];
        }
        return $id;
    }

    private function insertedSectionReply(int $pageId, array $result, string $message): void
    {
        if (!$result['ok']) $this->sectionReply($pageId, $result);
        $id = (int) $result['value'];
        $payload = ['section_id' => $id, 'message' => $message];
        if ($this->wantsJson()) {
            $service = $this->revisionService();
            $rows = $service->sectionObjects($service->working($pageId));
            foreach ($rows as $position => $raw) {
                if ((int) $raw->id !== $id) continue;
                $section = (new \App\Core\PageBuilderPresenter())->present([$raw], $this->mediaModel->forSections([$raw]))[0];
                $payload['position'] = $position;
                $payload['html'] = $this->renderPartial('admin/pages/sections/_card', ['section' => $section]);
                break;
            }
        }
        $this->sectionReply($pageId, $result, $payload);
    }

    private function sectionEditor(): SectionEditService
    {
        return new SectionEditService($this->revisionService(), $this->pageModel);
    }

    public function addSection($pageId)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $type = (string) ($_POST['type'] ?? 'rich_content');
        if (!\App\Core\SectionSchema::isOffered($type)) {
            $this->sectionReply((int) $pageId, ['ok' => false, 'code' => 422, 'message' => 'Este tipo de sección no se puede añadir.']);
        }
        $appSchemaVersion = \App\Core\SectionSchema::appSchemaVersion($type);
        $initialSettings = $appSchemaVersion === null ? [] : ['_app_schema_version' => $appSchemaVersion];
        $parentId = filter_var($_POST['parent_section_id'] ?? '', FILTER_VALIDATE_INT);
        $slot = (string) ($_POST['parent_slot'] ?? '');
        if (($_POST['parent_section_id'] ?? '') !== '' && $parentId === false) {
            $this->sectionReply((int) $pageId, ['ok' => false, 'code' => 422, 'message' => 'La fila de destino no es válida.']);
        }
        $result = $this->writeSections((int) $pageId, function (array &$draft) use ($pageId, $type, $initialSettings, $parentId, $slot) {
            $id = $this->insertDraftSection($draft, [
                'page_id' => (int) $pageId, 'type' => $type, 'is_enabled' => 1,
                'content_json' => json_encode(\App\Core\SectionSchema::appDefaultContent($type), JSON_THROW_ON_ERROR),
                'settings_json' => json_encode($initialSettings, JSON_THROW_ON_ERROR),
            ]);
            if ($parentId !== false && $parentId !== null) {
                (new \App\Services\PageCompositionService())->move($draft['sections'], $id, (int) $parentId, $slot, null);
                return ['id' => $id, 'reload' => true, 'focus_id' => $id];
            }
            return $id;
        });
        if ($result['ok']) $this->auditModel->log($this->currentUser->id, 'ADD_DRAFT_SECTION', 'pages', $pageId);
        if (is_array($result['value'] ?? null)) {
            $this->sectionReply((int) $pageId, $result, ['section_id' => $result['value']['id'], 'reload' => true, 'focus_id' => $result['value']['focus_id'], 'message' => 'Sección añadida a la fila.']);
            return;
        }
        $this->insertedSectionReply((int) $pageId, $result, 'Sección añadida al borrador.');
    }

    public function addCompositionRow($pageId): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        if (!\App\Services\PageCompositionSchema::installed(\App\Core\Database::getInstance()->getPdo())) {
            $this->sectionReply((int) $pageId, ['ok' => false, 'code' => 409, 'message' => 'Instala primero la migración aditiva de composición en la base de ensayo.']);
        }
        $service = new \App\Services\PageCompositionService();
        $result = $this->writeSections((int) $pageId, function (array &$draft) use ($service): array {
            $id = $service->addRow($draft['sections']);
            return ['id' => $id, 'reload' => true, 'focus_id' => $id];
        });
        $value = $result['value'] ?? [];
        $this->sectionReply((int) $pageId, $result, ['section_id' => $value['id'] ?? null, 'reload' => true, 'focus_id' => $value['focus_id'] ?? null, 'message' => 'Fila añadida al borrador.']);
    }

    public function updateCompositionRow($id): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $pageId = $this->sectionPage((int) $id);
        $columns = filter_var($_POST['columns'] ?? null, FILTER_VALIDATE_INT);
        $gap = filter_var($_POST['gap_px'] ?? null, FILTER_VALIDATE_INT);
        $ratio = (string) ($_POST['ratio'] ?? '1:1');
        $alignItems = (string) ($_POST['align_items'] ?? 'stretch');
        $stack = ($_POST['stack_mobile'] ?? '') === '1';
        $result = $this->writeSections($pageId, function (array &$draft) use ($id, $columns, $gap, $ratio, $alignItems, $stack): array {
            if ($columns === false || $gap === false) throw new \DomainException('Revisa el número de columnas y la separación.');
            $service = new \App\Services\PageCompositionService();
            $key = $this->sectionInDraft($draft, (int) $id);
            $row = $draft['sections'][$key];
            if (($row['type'] ?? '') !== \App\Core\PageCompositionContract::ROW_TYPE || !empty($row['deleted_at'])) {
                throw new \DomainException('La fila ya no existe en el borrador.');
            }
            if ($columns === 1) {
                foreach ($draft['sections'] as $child) {
                    if ((int) ($child['parent_section_id'] ?? 0) === (int) $id && ($child['parent_slot'] ?? '') === 'column_2' && empty($child['deleted_at'])) {
                        throw new \DomainException('Mueve primero el contenido de la segunda columna.');
                    }
                }
            }
            $settings = \App\Core\PageCompositionContract::normalizeSettings([
                'schema_version' => \App\Core\PageCompositionContract::VERSION,
                'columns' => $columns, 'ratio' => $ratio, 'gap_px' => $gap,
                'align_items' => $alignItems, 'stack_mobile' => $stack,
            ]);
            $draft['sections'][$key]['settings_json'] = json_encode($settings, JSON_THROW_ON_ERROR);
            $service->assertValid($draft['sections']);
            return ['id' => (int) $id, 'reload' => true, 'focus_id' => (int) $id];
        });
        $this->sectionReply($pageId, $result, ['section_id' => (int) $id, 'reload' => true, 'focus_id' => (int) $id, 'message' => 'Diseño de fila guardado.']);
    }

    public function moveSection($id): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $pageId = $this->sectionPage((int) $id);
        $parent = filter_var($_POST['parent_section_id'] ?? '', FILTER_VALIDATE_INT);
        $parentId = ($parent === false || $parent === null || $parent === '') ? null : (int) $parent;
        $slot = trim((string) ($_POST['parent_slot'] ?? ''));
        $position = filter_var($_POST['position'] ?? '', FILTER_VALIDATE_INT);
        $result = $this->writeSections($pageId, function (array &$draft) use ($id, $parentId, $slot, $position): array {
            (new \App\Services\PageCompositionService())->move($draft['sections'], (int) $id, $parentId, $slot === '' ? null : $slot, $position === false || $position === null ? null : (int) $position);
            return ['id' => (int) $id, 'reload' => true, 'focus_id' => (int) $id];
        });
        $this->sectionReply($pageId, $result, ['section_id' => (int) $id, 'reload' => true, 'focus_id' => (int) $id, 'message' => 'Sección movida.']);
    }

    public function compositionUndo($pageId): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $result = (new \App\Services\PageCompositionHistoryService())->undo((int) $pageId, (int) $this->currentUser->id, $this->expectedVersion());
        $this->sectionReply((int) $pageId, $result, ['reload' => true, 'message' => 'Cambio estructural deshecho.']);
    }

    public function compositionRedo($pageId): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $result = (new \App\Services\PageCompositionHistoryService())->redo((int) $pageId, (int) $this->currentUser->id, $this->expectedVersion());
        $this->sectionReply((int) $pageId, $result, ['reload' => true, 'message' => 'Cambio estructural rehecho.']);
    }

    public function saveCompositionTemplate($pageId): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $pageId = (int) $pageId;
        $expectedPageVersion = $this->expectedVersion();
        $revisions = $this->revisionService();
        if (!$expectedPageVersion || $revisions->version($pageId) !== $expectedPageVersion) {
            $this->json(['status' => 'conflict', 'message' => 'El borrador cambió; recarga la página antes de guardar la plantilla.'], 409);
        }
        try {
            $templateId = filter_var($_POST['template_id'] ?? '', FILTER_VALIDATE_INT);
            $templateVersion = filter_var($_POST['template_version'] ?? '', FILTER_VALIDATE_INT);
            $saved = (new \App\Services\PageCompositionTemplateService())->saveFromRow(
                $pageId,
                (int) ($_POST['row_id'] ?? 0),
                (int) $this->currentUser->id,
                (string) ($_POST['name'] ?? ''),
                (string) ($_POST['category'] ?? 'general'),
                (string) ($_POST['description'] ?? ''),
                $templateId === false || $templateId === null || $templateId < 1 ? null : (int) $templateId,
                $templateVersion === false || $templateVersion === null || $templateVersion < 1 ? null : (int) $templateVersion,
                ($_POST['preserve_global_links'] ?? '') === '1',
            );
            $this->json(['status' => 'success', 'message' => 'Plantilla guardada como versión ' . $saved['version'] . '.', 'template' => $saved]);
        } catch (\DomainException $error) {
            $this->json(['status' => 'error', 'message' => $error->getMessage()], 422);
        } catch (\Throwable $error) {
            app_log('[pages] composition template save failed: ' . $error->getMessage(), ['page_id' => $pageId]);
            $this->json(['status' => 'error', 'message' => 'No se pudo guardar la plantilla.'], 500);
        }
    }

    public function insertCompositionTemplate($pageId): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $pageId = (int) $pageId;
        $templateId = filter_var($_POST['template_id'] ?? null, FILTER_VALIDATE_INT);
        if ($templateId === false || $templateId === null || $templateId < 1) {
            $this->sectionReply($pageId, ['ok' => false, 'code' => 422, 'message' => 'Selecciona una plantilla válida.']);
        }
        try {
            $substitutions = json_decode((string) ($_POST['media_substitutions'] ?? '{}'), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($substitutions) || count($substitutions) > 100) throw new \DomainException('Las sustituciones de medios no son válidas.');
            $service = new \App\Services\PageCompositionTemplateService();
            $result = $this->writeSections($pageId, function (array &$draft) use ($service, $templateId, $substitutions): array {
                $inserted = $service->appendToDraft($draft, (int) $templateId, (string) ($_POST['insert_mode'] ?? 'copy'), $substitutions);
                return ['id' => $inserted['row_id'], 'missing_apps' => $inserted['missing_apps'], 'reload' => true, 'focus_id' => $inserted['row_id']];
            });
            if (!$result['ok']) { $this->sectionReply($pageId, $result); return; }
            $this->auditModel->log($this->currentUser->id, 'INSERT_DRAFT_COMPOSITION_TEMPLATE', 'pages', $pageId, ['template_id' => (int) $templateId]);
            $value = $result['value'];
            $this->sectionReply($pageId, $result, ['section_id' => $value['id'], 'reload' => true, 'focus_id' => $value['focus_id'], 'missing_apps' => $value['missing_apps'], 'message' => 'Composición insertada como copia independiente.']);
        } catch (\JsonException|\DomainException $error) {
            $this->sectionReply($pageId, ['ok' => false, 'code' => 422, 'message' => $error->getMessage()]);
        }
    }

    public function archiveCompositionTemplate($id): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $version = filter_var($_POST['template_version'] ?? null, FILTER_VALIDATE_INT);
        $ok = $version !== false && $version !== null
            && (new \App\Services\PageCompositionTemplateService())->archive((int) $id, (int) $version);
        if (!$ok) $this->json(['status' => 'conflict', 'message' => 'La plantilla cambió o ya está archivada.'], 409);
        $this->json(['status' => 'success', 'message' => 'Plantilla archivada.']);
    }

    public function restoreCompositionTemplateVersion($id): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        try {
            $service = new \App\Services\PageCompositionTemplateService();
            $version = $service->restoreVersion(
                (int) $id,
                (int) ($_POST['target_version'] ?? 0),
                (int) ($_POST['template_version'] ?? 0),
                (int) $this->currentUser->id,
            );
            $this->json(['status' => 'success', 'message' => 'Versión restaurada como versión ' . $version . '.']);
        } catch (\DomainException $error) {
            $this->json(['status' => 'conflict', 'message' => $error->getMessage()], 409);
        }
    }

    /**
     * Lazy-load the edit form for a single section (Fase 3). Returns the
     * rendered <form> HTML as JSON so the page builder can inject it into the
     * card's edit panel on the first "Editar" click, keeping the initial DOM
     * light. GET request → exempt from CSRF (read-only).
     */
    public function sectionForm($id)
    {
        $this->requireRole('EDITOR');
        $section = $this->sectionEditor()->find($this->sectionPage((int) $id), (int) $id);
        if (!$section) {
            $this->json(['status' => 'error', 'message' => 'Sección no encontrada.'], 404);
        }

        if (isset($_GET['design_preview'])) {
            $raw = $_GET['design_preview'];
            $input = is_string($raw) && strlen($raw) <= 10000 ? json_decode($raw, true) : null;
            $design = \App\Core\ResponsiveDesign::normalize($input, $invalid);
            $ids = \App\Core\SectionMedia::idsFrom($design);
            $images = $ids ? $this->mediaModel->findByIds($ids) : [];
            $this->json([
                'status' => 'success',
                'valid' => !$invalid,
                'css' => \App\Core\ResponsiveDesign::css(\App\Core\ResponsiveDesign::scope((int) $section->id), $design, $images),
            ]);
        }

        $media  = $this->mediaModel->forSections([$section]);
        $videos = array_filter($media, static fn ($file) => $file->kind === 'video');
        $pres  = (new \App\Core\PageBuilderPresenter())->present([$section], $media);
        try {
            $available_forms = (new \App\Models\FormModel())->listForms();
        } catch (\Throwable $e) {
            $available_forms = [];
        }

        $html = $this->renderPartial('admin/pages/sections/_form_wrapper', [
            'section'         => $pres[0],
            'page_id'         => (int) $section->page_id,
            'global_pages'    => !empty($section->reusable_id)
                ? (new \App\Models\ReusableSectionModel())->referencingPages((int) $section->reusable_id) : [],
            'media'           => $media,
            'videos'          => $videos,
            'available_forms' => $available_forms,
            'color_library'   => in_array($pres[0]['type'], ['two_column','product_catalog'], true)
                ? \App\Services\BrandColorLibrary::load(new \App\Models\SettingsModel()) : [],
            'allowed_fonts'   => \App\Core\BrandingPresenter::ALLOWED_FONTS,
            'custom_fonts'    => \App\Core\BrandingPresenter::loadCustomFonts(new \App\Models\SettingsModel()),
        ]);

        $scripts = [];
        foreach ($pres[0]['editor_resources'] ?? [] as $resource) {
            $scripts[] = URLROOT . '/' . $resource . '?v=' . filemtime(APPROOT . '/' . $resource);
        }
        $this->json(['status' => 'success', 'html' => $html, 'editor_scripts' => $scripts]);
    }

    public function updateSection($id)
    {
        $this->requireRole('EDITOR');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['status' => 'error', 'message' => 'Sección no encontrada.'], 404);
        }
        $pageId = $this->sectionPage((int) $id);
        $result = $this->sectionEditor()->save(new SectionEditInput(
            pageId: $pageId,
            sectionId: (int) $id,
            authorId: (int) $this->currentUser->id,
            expectedVersion: $this->expectedVersion(),
            content: (array) ($_POST['content'] ?? []),
            settings: (array) ($_POST['settings'] ?? []),
            scope: (string) ($_POST['global_scope'] ?? 'page'),
        ));
        if ($result->errorCode === 404) {
            $this->json(['status' => 'error', 'message' => $result->message], 404);
        }
        if ($result->errors) {
            $payload = ['status' => 'error', 'message' => $result->message, 'errors' => $result->errors];
            if ($this->wantsJson()) {
                $this->json($payload, 422);
            }
            $this->respond($payload, 'admin/pages/edit/' . $pageId);
        }
        if ($result->version !== null) {
            $this->auditModel->log($this->currentUser->id, 'UPDATE_DRAFT_SECTION', 'pages', $pageId);
        }
        $this->sectionWriteReply($pageId, $result->version, $result->conflict, $result->message, $result->errorCode, [
            'section_id' => (int) $id,
            'display_label' => $result->label,
            'is_global' => $result->isGlobal,
            'refresh_form' => $result->refreshForm,
            'message' => $result->message,
        ]);
    }

    public function deleteSection($id)
    {
        $this->sectionAction((int) $id, 'trash');
    }

    public function restoreSection($id)
    {
        $this->sectionAction((int) $id, 'restore');
    }

    public function deletePermanentSection($id)
    {
        $this->sectionAction((int) $id, 'purge');
    }

    public function toggleSection($id)
    {
        $this->sectionAction((int) $id, 'toggle');
    }

    private function sectionAction(int $id, string $action): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $pageId = $this->sectionPage($id);
        $result = $this->writeSections($pageId, function (array &$draft) use ($id, $action) {
            $key = $this->sectionInDraft($draft, $id);
            $row = $draft['sections'][$key];
            if (in_array($action, ['restore','purge'], true) !== !empty($row['deleted_at'])) {
                throw new \DomainException('La sección ya cambió de estado.');
            }
            $composition = new \App\Services\PageCompositionService();
            $isRow = ($row['type'] ?? '') === \App\Core\PageCompositionContract::ROW_TYPE;
            $isNested = !empty($row['parent_section_id']);
            switch ($action) {
                case 'trash': $composition->deleteSubtree($draft['sections'], $id); break;
                case 'restore': $composition->restoreSubtree($draft['sections'], $id); break;
                case 'purge': $composition->deleteSubtree($draft['sections'], $id, true); break;
                case 'toggle': $draft['sections'][$key]['is_enabled'] = empty($row['is_enabled']) ? 1 : 0; break;
            }
            $current = null;
            foreach ($draft['sections'] as $candidate) if ((int) ($candidate['id'] ?? 0) === $id) { $current = $candidate; break; }
            return [
                'id' => $id,
                'enabled' => !empty($current['is_enabled']),
                'deleted_at' => $current['deleted_at'] ?? date('Y-m-d H:i:s'),
                'deleted_at_fmt' => empty($current['deleted_at']) ? '' : date('d/m/Y H:i', strtotime($current['deleted_at'])),
                'reload' => $isRow || $isNested,
                'focus_id' => ($isRow || $isNested)
                    ? ((in_array($action, ['trash', 'purge'], true))
                        ? (!empty($row['parent_section_id']) ? (int) $row['parent_section_id'] : 'draft-trash')
                        : $id)
                    : null,
            ];
        });
        if ($result['ok']) $this->auditModel->log($this->currentUser->id, 'DRAFT_SECTION_' . strtoupper($action), 'pages', $pageId);
        if ($action === 'restore' && $result['ok'] && empty(($result['value'] ?? [])['reload'])) {
            $card = $result;
            $card['value'] = $id;
            $this->insertedSectionReply($pageId, $card, 'Sección restaurada en el borrador.');
            return;
        }
        $this->sectionReply($pageId, $result, ['section_id' => $id] + ($result['value'] ?? []));
    }

    public function reorderSections($pageId)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $order = array_values(array_map('intval', (array) ($_POST['order'] ?? [])));
        $parent = filter_var($_POST['parent_section_id'] ?? '', FILTER_VALIDATE_INT);
        $parentId = ($parent === false || $parent === null || $parent === '' || $parent === 0) ? null : (int) $parent;
        $slot = trim((string) ($_POST['parent_slot'] ?? ''));
        $result = $this->writeSections((int) $pageId, function (array &$draft) use ($order, $parentId, $slot) {
            (new \App\Services\PageCompositionService())->reorder($draft['sections'], $order, $parentId, $slot === '' ? null : $slot);
            return true;
        });
        if ($result['ok']) $this->auditModel->log($this->currentUser->id, 'REORDER_DRAFT_SECTIONS', 'pages', $pageId);
        $this->sectionReply((int) $pageId, $result);
    }

    public function duplicateSection($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $pageId = $this->sectionPage((int) $id);
        $result = $this->writeSections($pageId, function (array &$draft) use ($id) {
            $row = $draft['sections'][$this->sectionInDraft($draft, (int) $id)];
            if (!empty($row['deleted_at'])) throw new \DomainException('Restaura primero la sección.');
            $newId = (new \App\Services\PageCompositionService())->duplicate($draft['sections'], (int) $id);
            $isRow = ($row['type'] ?? '') === \App\Core\PageCompositionContract::ROW_TYPE;
            $nested = !empty($row['parent_section_id']);
            return $isRow || $nested ? ['id' => $newId, 'reload' => true, 'focus_id' => $newId] : $newId;
        });
        if ($result['ok']) $this->auditModel->log($this->currentUser->id, 'DUPLICATE_DRAFT_SECTION', 'pages', $pageId);
        if ($result['ok'] && is_array($result['value'] ?? null)) {
            $this->sectionReply($pageId, $result, ['section_id' => $result['value']['id'], 'reload' => true, 'focus_id' => $result['value']['focus_id'], 'message' => 'Composición duplicada en el borrador.']);
            return;
        }
        $this->insertedSectionReply($pageId, $result, 'Sección duplicada en el borrador.');
    }

    /** Export this draft block to the library and link it in the working copy. */
    public function saveSectionAsGlobal($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $pageId = $this->sectionPage((int) $id);
        $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150);
        $category = mb_substr(trim((string) ($_POST['category'] ?? 'general')), 0, 80);
        $description = mb_substr(trim(strip_tags((string) ($_POST['description'] ?? ''))), 0, 500);
        $result = $this->writeSections($pageId, function (array &$draft) use ($id, $name, $category, $description) {
            $row =& $draft['sections'][$this->sectionInDraft($draft, (int) $id)];
            if (!empty($row['deleted_at'])) throw new \DomainException('Restaura primero la sección.');
            if (!empty($row['reusable_id'])) return (int) $id;
            $reusable = new \App\Models\ReusableSectionModel();
            $newId = $reusable->create($name ?: $row['type'], $row['type'], $row['content_json'], $row['settings_json'], [
                'category' => $category ?: 'general', 'description' => $description,
            ]);
            if (!$newId || !($block = $reusable->getById($newId))) throw new \RuntimeException('Global block could not be created.');
            \App\Services\PageRevisionService::attachGlobal($row, (array) $block);
            return (int) $id;
        });
        if ($result['ok']) $this->auditModel->log($this->currentUser->id, 'SAVE_DRAFT_SECTION_GLOBAL', 'pages', $pageId);
        $this->insertedSectionReply($pageId, $result, 'Bloque copiado a la biblioteca compartida.');
    }

    public function addGlobalSection($pageId)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $reusableId = (int) ($_POST['reusable_id'] ?? 0);
        $parentId = filter_var($_POST['parent_section_id'] ?? '', FILTER_VALIDATE_INT);
        $slot = (string) ($_POST['parent_slot'] ?? '');
        if (($_POST['parent_section_id'] ?? '') !== '' && $parentId === false) {
            $this->sectionReply((int) $pageId, ['ok' => false, 'code' => 422, 'message' => 'La fila de destino no es válida.']);
        }
        $result = $this->writeSections((int) $pageId, function (array &$draft) use ($reusableId, $pageId, $parentId, $slot) {
            $block = (new \App\Models\ReusableSectionModel())->getById($reusableId);
            if (!$block) throw new \DomainException('Bloque global no disponible.');
            $mode = (string) ($_POST['insert_mode'] ?? '');
            if (!in_array($mode, ['copy', 'linked'], true)) throw new \DomainException('Elige copia independiente o componente vinculado.');
            $row = [
                'page_id' => (int) $pageId, 'type' => $block->type, 'is_enabled' => 1,
                'content_json' => $block->content_json, 'settings_json' => $block->settings_json,
            ];
            if ($mode === 'linked') \App\Services\PageRevisionService::attachGlobal($row, (array) $block);
            $id = $this->insertDraftSection($draft, $row);
            if ($parentId !== false && $parentId !== null && $parentId !== '') {
                (new \App\Services\PageCompositionService())->move($draft['sections'], $id, (int) $parentId, $slot, null);
                return ['id' => $id, 'reload' => true, 'focus_id' => $id];
            }
            return $id;
        });
        if ($result['ok']) $this->auditModel->log($this->currentUser->id, 'ADD_GLOBAL_DRAFT_SECTION', 'pages', $pageId);
        $message = ($_POST['insert_mode'] ?? '') === 'copy'
            ? 'Copia independiente añadida; los cambios futuros al componente no la modificarán.'
            : 'Componente vinculado añadido; sus cambios globales se aplicarán al publicar.';
        if (is_array($result['value'] ?? null)) {
            $this->sectionReply((int) $pageId, $result, ['section_id' => $result['value']['id'], 'reload' => true, 'focus_id' => $result['value']['focus_id'], 'message' => $message]);
            return;
        }
        $this->insertedSectionReply((int) $pageId, $result, $message);
    }

    /** Read the working-copy payload used by the editor's cross-page clipboard. */
    public function copySectionData($id): void
    {
        $this->requireRole('EDITOR');
        $pageId = (int) ($_GET['page_id'] ?? 0);
        $draft = $this->revisionService()->working($pageId);
        try {
            $row = $draft['sections'][$this->sectionInDraft($draft, (int) $id)];
            if (!empty($row['deleted_at'])) $this->json(['status' => 'error', 'message' => 'Restaura la sección antes de copiarla.'], 422);
            $payload = [
                'type' => (string) $row['type'],
                'content' => json_decode($row['content_json'] ?? '{}', true, 512, JSON_THROW_ON_ERROR),
                'settings' => json_decode($row['settings_json'] ?? '{}', true, 512, JSON_THROW_ON_ERROR),
            ];
            if (strlen(json_encode($payload)) > 500000) $this->json(['status' => 'error', 'message' => 'La sección supera el tamaño permitido para copiar.'], 413);
            $this->json(['status' => 'success', 'section' => $payload]);
        } catch (\Throwable) {
            $this->json(['status' => 'error', 'message' => 'No se pudo leer la sección del borrador.'], 404);
        }
    }

    /** Paste a revalidated independent section into the destination draft. */
    public function pasteSection($pageId): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $raw = (string) ($_POST['section_json'] ?? '');
        try {
            $validated = (new \App\Services\SectionClipboardService())->validate($raw);
            $type = $validated['type'];
            $content = $validated['content'];
            $settings = $validated['settings'];
            $contentJson = json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $settingsJson = json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $result = $this->writeSections((int) $pageId, function (array &$draft) use ($pageId, $type, $contentJson, $settingsJson) {
                return $this->insertDraftSection($draft, [
                    'page_id' => (int) $pageId, 'type' => $type, 'is_enabled' => 1,
                    'content_json' => $contentJson, 'settings_json' => $settingsJson,
                    'reusable_id' => null, 'reusable_version' => null,
                ]);
            });
            if (!$result['ok']) { $this->sectionReply((int) $pageId, $result); return; }
            $this->auditModel->log($this->currentUser->id, 'PASTE_DRAFT_SECTION', 'pages', (int) $pageId, ['type' => $type]);
            $this->insertedSectionReply((int) $pageId, $result, 'Copia independiente pegada en el borrador con sus estilos responsive.');
        } catch (\DomainException $error) {
            $code = str_contains($error->getMessage(), 'tamaño permitido') ? 413 : 422;
            $this->json(['status' => 'error', 'message' => $error->getMessage()], $code);
        } catch (\Throwable $error) {
            app_log('[pages] pasted section rejected: ' . $error->getMessage(), ['page_id' => (int) $pageId]);
            $this->json(['status' => 'error', 'message' => 'No se pudo pegar la sección en el borrador.'], 500);
        }
    }

    public function globalComponentImpact($id): void
    {
        $this->requireRole('EDITOR');
        $library = new \App\Models\ReusableSectionModel();
        $block = $library->getById((int) $id);
        if (!$block) $this->json(['status' => 'error', 'message' => 'El componente ya no existe.'], 404);
        $pages = array_map(static fn ($page) => (string) $page->title, $library->referencingPages((int) $id));
        $this->json(['status' => 'success', 'component' => ['id' => (int) $block->id, 'name' => (string) $block->name, 'version' => (int) ($block->version ?? 1)], 'affected_pages' => $pages]);
    }

    public function renameGlobalComponent($id): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $library = new \App\Models\ReusableSectionModel();
        $block = $library->getById((int) $id);
        $expected = (int) ($_POST['version'] ?? 0);
        if (!$block) $this->json(['status' => 'error', 'message' => 'El componente ya no existe.'], 404);
        if ($expected < 1 || (int) ($block->version ?? 1) !== $expected) $this->json(['status' => 'conflict', 'message' => 'Otra persona modificó el componente. Recarga la biblioteca y revisa el cambio.'], 409);
        $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150);
        $category = mb_substr(trim((string) ($_POST['category'] ?? '')), 0, 80);
        $description = mb_substr(trim(strip_tags((string) ($_POST['description'] ?? ''))), 0, 500);
        $thumbnailRaw = trim((string) ($_POST['thumbnail_media_id'] ?? ''));
        $thumbnailId = $thumbnailRaw === '' ? null : filter_var($thumbnailRaw, FILTER_VALIDATE_INT);
        $thumbnailMedia = $thumbnailId ? (new \App\Models\MediaModel())->findByIds([(int) $thumbnailId])[(int) $thumbnailId] ?? null : null;
        if ($name === '' || $category === '' || ($thumbnailRaw !== '' && (!$thumbnailMedia || !empty($thumbnailMedia->deleted_at)))) {
            $this->json(['status' => 'error', 'message' => 'Revisa nombre, categoría y miniatura. Usa el ID de un medio vigente o deja la miniatura vacía.'], 422);
        }
        if (!$library->updateMetadata((int) $id, $name, $category, $description, $thumbnailId ? (int) $thumbnailId : null, $expected)) {
            $this->json(['status' => 'conflict', 'message' => 'No se guardaron los metadatos porque el componente cambió. Recarga la biblioteca.'], 409);
        }
        $this->auditModel->log($this->currentUser->id, 'UPDATE_GLOBAL_COMPONENT', 'reusable_sections', (int) $id);
        $this->json(['status' => 'success', 'message' => 'Componente actualizado.']);
    }

    public function duplicateGlobalComponent($id): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $source = (new \App\Models\ReusableSectionModel())->getById((int) $id);
        if (!$source) $this->json(['status' => 'error', 'message' => 'El componente ya no existe.'], 404);
        $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150);
        if ($name === '') $this->json(['status' => 'error', 'message' => 'Indica un nombre para la copia.'], 422);
        $newId = (new \App\Models\ReusableSectionModel())->duplicate((int) $id, $name);
        if (!$newId) $this->json(['status' => 'error', 'message' => 'No se pudo duplicar el componente.'], 500);
        $this->auditModel->log($this->currentUser->id, 'DUPLICATE_GLOBAL_COMPONENT', 'reusable_sections', (int) $newId);
        $this->json(['status' => 'success', 'message' => 'Componente duplicado como elemento independiente.', 'component_id' => (int) $newId]);
    }

    public function archiveGlobalComponent($id): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $ok = (new \App\Models\ReusableSectionModel())->archive((int) $id, (int) ($_POST['version'] ?? 0));
        if (!$ok) $this->json(['status' => 'conflict', 'message' => 'No se archivó: el componente cambió o ya estaba archivado. Recarga la biblioteca.'], 409);
        $this->auditModel->log($this->currentUser->id, 'ARCHIVE_GLOBAL_COMPONENT', 'reusable_sections', (int) $id);
        $this->json(['status' => 'success', 'message' => 'Componente archivado. Las instancias existentes se conservan.']);
    }

    /** Delete a global block (bakes content back into referencing sections). */
    public function deleteGlobalBlock($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $reusable = new \App\Models\ReusableSectionModel();
        $ok = $reusable->delete((int) $id, (int) $this->currentUser->id, (int) ($_POST['version'] ?? 0));
        $this->auditModel->log($this->currentUser->id, 'DELETE_GLOBAL_BLOCK', 'reusable_sections', $id);
        $this->respond(['status' => $ok ? 'success' : 'conflict', 'message' => $ok ? 'Componente eliminado; las instancias quedaron como copias independientes.' : 'No se eliminó: recarga la biblioteca y vuelve a revisar el impacto.'], 'admin/pages');
    }

    public function publicationReview($id): void
    {
        $this->requireRole('EDITOR');
        header('Cache-Control: private, no-store');
        $page = $this->pageModel->findById((int) $id);
        if (!$page) $this->json(['status' => 'error', 'message' => 'Página no encontrada.'], 404);
        if ((int) ($_GET['version'] ?? 0) !== (int) $page->edit_version) {
            $this->saveError(['conflict' => true, 'version' => $page->edit_version]);
        }
        $review = $this->revisionService()->publicationReview((int) $id);
        $this->json(['status' => 'success'] + $review);
    }

    public function publishNow($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $result = $this->revisionService()->publishWorking((int) $id, (int) $this->currentUser->id, $this->expectedVersion());
        if ($result->version !== null) {
            $this->auditModel->log($this->currentUser->id, 'PUBLISH_PAGE_DRAFT', 'pages', $id, ['global_pages' => $result->affectedPageIds]);
            $this->pageSaved((int) $id, 'publish', $result->pageData);
            foreach ($result->affectedPageIds as $affected) {
                $this->pageSaved($affected, 'global', []);
            }
        }
        $message = $result->status === 'SCHEDULED' ? 'Publicación programada.' : 'Versión publicada.';
        $this->sectionWriteReply((int) $id, $result->version, $result->conflict, $result->message, $result->errorCode, ['message' => $message]);
    }

    public function setToDraft($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $result = $this->revisionService()->unpublish((int) $id, (int) $this->currentUser->id, $this->expectedVersion());
        if ($result['ok']) {
            $this->auditModel->log($this->currentUser->id, 'UNPUBLISH_PAGE', 'pages', $id);
            $this->pageSaved((int) $id, 'unpublish', []);
        }
        $this->sectionReply((int) $id, $result, ['message' => 'Página despublicada. El borrador sigue disponible.']);
    }

    private function pageSaved(int $id, string $action, array $data): void
    {
        try {
            \App\Core\Apps\HookManager::instance()->doAction('page.saved', $id, $action, $data);
        } catch (\Throwable $e) {
            app_log('[apps] hook page.saved failed: ' . $e->getMessage(), ['page_id' => $id]);
        }
    }

    /* Category Handlers */

    public function categories()
    {
        $this->requireRole('EDITOR');

        $editCategory = null;
        $seo = null;

        // Edit mode: ?edit=ID loads the category form pre-filled + SEO panel.
        if (!empty($_GET['edit'])) {
            $editId = (int) $_GET['edit'];
            $editCategory = $this->categoryModel->getById($editId);
            if ($editCategory) {
                $seo = (new \App\Models\SeoMetaModel())->get('page_category', $editId);
            }
        }

        $this->twig('admin/pages/categories', $this->adminLayoutData([
            'active_key'   => 'pages.categories',
            'title'        => __('categories_pages_title'),
            'categories'   => $this->categoryModel->getAll() ?: [],
            'editCategory' => $editCategory,
            'seo'          => $seo,
            'default_meta_description' => (($siteSeo = (new \App\Models\SettingsModel())->get('seo'))->meta_description ?? '') ?: ($siteSeo->meta_desc ?? ''),
            'default_og_image' => $this->defaultOgImage(),
        ]));
    }

    public function saveCategory()
    {
        $this->requirePost();
        $this->requireRole('EDITOR');

        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') {
            header('Location: ' . URLROOT . '/admin/pages/categories?error=missing_name');
            exit;
        }
        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name), '-'));
        if ($slug === '') $slug = 'categoria-' . time();
        $parentId = !empty($_POST['parent_id']) ? (int) $_POST['parent_id'] : null;

        if (!empty($_POST['id'])) {
            $catId = (int) $_POST['id'];
            $this->categoryModel->update($catId, $name, $slug, $parentId);
            $action = 'UPDATE_PAGE_CATEGORY';
        } else {
            $this->categoryModel->create($name, $slug, $parentId);
            $catId = (int) \App\Core\Database::getInstance()->lastInsertId();
            $action = 'CREATE_PAGE_CATEGORY';
        }

        // Persist SEO metadata (polymorphic seo_meta, entity_type = 'page_category').
        (new \App\Models\SeoMetaModel())->save(
            'page_category', $catId,
            \App\Models\SeoMetaModel::fromPost($_POST)
        );

        $this->auditModel->log($this->currentUser->id, $action, 'page_categories', $catId, ['slug' => $slug]);

        header('Location: ' . URLROOT . '/admin/pages/categories?success=1');
        exit;
    }

    public function deleteCategory($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');

        $this->categoryModel->delete((int) $id);
        (new \App\Models\SeoMetaModel())->delete('page_category', (int) $id);
        $this->auditModel->log($this->currentUser->id, 'DELETE_PAGE_CATEGORY', 'page_categories', (int) $id);

        header('Location: ' . URLROOT . '/admin/pages/categories?success=1');
        exit;
    }

    public function runScheduler()
    {
        $this->requireRole('SUPER_ADMIN');
        $pdo = \App\Core\Database::getInstance()->getPdo();
        $counts = ['PUBLISHED' => 0, 'EXPIRED' => 0];
        $changed = [];
        try {
            $pdo->beginTransaction();
            $due = $pdo->query("SELECT id, CASE WHEN unpublish_at <= NOW() THEN 'EXPIRED' ELSE 'PUBLISHED' END AS next_status
                FROM pages WHERE deleted_at IS NULL AND (
                    (status='SCHEDULED' AND publish_at<=NOW()) OR (status='PUBLISHED' AND unpublish_at<=NOW())
                ) FOR UPDATE")->fetchAll(\PDO::FETCH_ASSOC);
            $page = $pdo->prepare('UPDATE pages SET status=?, edit_version=edit_version+1 WHERE id=?');
            $nav = $pdo->prepare('UPDATE nav_menus SET is_active=? WHERE page_id=? AND deleted_at IS NULL');
            foreach ($due as $row) {
                $status = $row['next_status'];
                $page->execute([$status, $row['id']]);
                $nav->execute([$status === 'PUBLISHED' ? 1 : 0, $row['id']]);
                $counts[$status]++;
                $changed[] = (int) $row['id'];
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            app_log('[pages] scheduler failed: ' . $e->getMessage());
            $this->json(['status' => 'error', 'message' => 'No se pudo ejecutar el programador.'], 500);
        }
        if ($changed) (new \App\Core\CacheService())->clearAll();
        foreach ($changed as $id) $this->pageSaved($id, 'schedule', []);
        $published = $counts['PUBLISHED'];
        $expired = $counts['EXPIRED'];

        $this->auditModel->log($this->currentUser->id, 'run_scheduler', 'pages', null, ['published' => $published, 'expired' => $expired]);

        if (!empty($_GET['json'])) {
            echo json_encode(['status' => 'ok', 'published' => $published, 'expired' => $expired]);
        } else {
            header('Location: ' . URLROOT . '/admin/pages?scheduler=ran&published=' . $published . '&expired=' . $expired);
        }
        exit;
    }

    private function defaultOgImage(): string
    {
        $settings = (new \App\Models\SettingsModel())->get('seo');
        $path = trim((string) ($settings->og_image ?? ''));
        if ($path === '') return URLROOT . '/imag/logo-eolo-web-white.svg';
        if (preg_match('#^https?://#i', $path)) return $path;
        return URLROOT . '/' . ltrim($path, '/');
    }
}
