<?php

declare (strict_types=1);
namespace App\Apps\EoloCatalog\Controllers;

use App\Controllers\Admin\BaseAdminController;
use App\Apps\EoloCatalog\{Repository, ProductInput, CatalogView};
use App\Models\AppModel;
use App\Core\CacheService;
final class AdminController extends BaseAdminController
{
    private Repository $repo;
    public function __construct()
    {
        parent::__construct();
        $this->requireRole('EDITOR');
        $this->repo = new Repository();
    }

    public function index(): void
    {
        $view = in_array($_GET['view'] ?? '', ['products','categories','settings'], true) ? $_GET['view'] : 'products';
        $categoryErrors = $_SESSION['catalog_category_errors'] ?? [];
        $categoryInput = $_SESSION['catalog_category_input'] ?? '';
        unset($_SESSION['catalog_category_errors'], $_SESSION['catalog_category_input']);
        $filters = array_filter($_GET, 'is_string');
        $list = $this->repo->listing($filters, true, max(1, (int) ($_GET['page'] ?? 1)));
        $previews = array_column(CatalogView::products($list['rows'], true, false, true), null, 'uuid');
        foreach ($list['rows'] as &$row) {
            $row['data'] = json_decode($row['draft_json'], true);
            $row['cover'] = $previews[$row['uuid']]['images'][0] ?? null;
        }
        $this->twig('@app_eolo_catalog/index', $this->adminLayoutData($list + [
            'title' => 'Catálogo de productos',
            'catalog_view' => $view,
            'category_counts' => $this->repo->categoryCounts(),
            'category_errors' => $categoryErrors,
            'category_input' => $categoryInput,
            'active_key' => 'app.eolo-catalog',
            'categories' => $this->repo->categories(),
            'config' => $this->repo->config(),
            'filters' => $filters,
            'notice' => $_SESSION['catalog_notice'] ?? '',
        ]));
        unset($_SESSION['catalog_notice']);
    }

    public function create(): void
    {
        $this->form('new');
    }

    public function edit($id): void
    {
        $this->form((string) $id);
    }

    private function form(string $id, array $input = [], array $errors = []): void
    {
        $notice = $_SESSION['catalog_notice'] ?? '';
        unset($_SESSION['catalog_notice']);
        $row = $id === 'new' ? null : $this->repo->find($id);
        if ($id !== 'new' && !$row) {
            http_response_code(404);
            echo 'Producto no encontrado.';
            return;
        }
        $data = $input ?: ($row ? json_decode($row['draft_json'], true) : [
            'title' => '',
            'summary' => '',
            'description' => '',
            'category_uuid' => '',
            'images' => [],
            'variants' => [],
            'price_mode' => 'inquiry',
            'amount' => null,
            'currency' => 'PEN',
            'availability' => 'available',
            'has_variants' => false,
            'featured' => false,
            'features' => '',
            'contact_label' => '',
            'contact_url' => '',
        ]);
        $media = (new \App\Models\MediaModel())->findByIds(array_column($data['images'] ?? [], 'media_id'));
        $this->twig('@app_eolo_catalog/edit', $this->adminLayoutData([
            'title' => $id === 'new' ? 'Añadir producto' : 'Editar producto',
            'active_key' => 'app.eolo-catalog',
            'id' => $id,
            'product' => $data,
            'row' => $row,
            'errors' => $errors,
            'notice' => $notice,
            'media' => $media,
            'categories' => $this->repo->categories(),
            'currencies' => ProductInput::CURRENCIES,
            'availability' => ProductInput::AVAILABILITY,
            'config' => $this->repo->config(),
            'usages' => $row ? $this->repo->usages($id) : [],
        ]));
    }

    public function save($id): void
    {
        $publishAfterSave = ($_POST['intent'] ?? '') === 'publish';
        if ($publishAfterSave && ($_POST['confirm_publish'] ?? '') !== '1') {
            http_response_code(422);
            $this->form((string) $id, $_POST, ['publication' => 'Confirma que quieres publicar los cambios actuales.']);
            return;
        }
        [$data, $errors] = ProductInput::validate($_POST, $this->repo->config()['image_limit'], $this->repo->categories());
        $draftSaved = false;
        if (!$errors) {
            try {
                $uuid = $this->repo->save((string) $id, $data, (int) ($_POST['version'] ?? 0));
                $draftSaved = true;
                $this->auditModel->log($this->currentUser->id, 'SAVE_CATALOG_DRAFT', 'app_catalog_products', null, ['uuid' => $uuid]);
                if ($publishAfterSave) {
                    $savedVersion = $id === 'new' ? 1 : (int) ($_POST['version'] ?? 0) + 1;
                    $this->repo->publish($uuid, $savedVersion);
                    $this->auditModel->log($this->currentUser->id, 'PUBLISH_CATALOG', 'app_catalog_products', null, ['uuid' => $uuid]);
                    $_SESSION['catalog_notice'] = 'Cambios guardados y producto publicado.';
                    $this->redirect('/edit/' . $uuid);
                }
                $this->redirect('/edit/' . $uuid);
            } catch (\DomainException $e) {
                $errors[$publishAfterSave ? 'publication' : 'title'] = $publishAfterSave && $draftSaved
                    ? 'El borrador se guardó, pero no se publicó. ' . $e->getMessage()
                    : $e->getMessage();
            } catch (\Throwable $e) {
                app_log('[catalog] ' . $e->getMessage());
                $errors[$publishAfterSave ? 'publication' : 'title'] = $publishAfterSave && $draftSaved
                    ? 'El borrador se guardó, pero no se pudo publicar. Revisa la ficha y vuelve a intentarlo.'
                    : 'No se pudo guardar. Inténtalo de nuevo.';
            }
        }
        http_response_code(422);
        $this->form((string) $id, $data ?: ['title' => '', 'images' => [], 'variants' => []], $errors);
    }

    public function publish($id): void
    {
        $this->change('publish', (string) $id);
    }

    public function archive($id): void
    {
        $this->change('archive', (string) $id);
    }

    private function change(string $action, string $id): void
    {
        try {
            if (($_POST['confirm'] ?? '') !== '1') {
                throw new \DomainException('Confirma el alcance de este cambio.');
            }
            $this->repo->{$action}($id, (int) ($_POST['version'] ?? 0));
            $this->auditModel->log($this->currentUser->id, strtoupper($action) . '_CATALOG', 'app_catalog_products', null, ['uuid' => $id]);
            $_SESSION['catalog_notice'] = $action === 'publish' ? 'Producto publicado.' : 'Producto archivado.';
            $this->redirect();
        } catch (\DomainException $e) {
            http_response_code(422);
            $this->form($id, [], ['publication' => $e->getMessage()]);
        }
    }

    public function duplicate($id): void
    {
        $this->redirect('/edit/' . $this->repo->duplicate((string) $id));
    }

    public function preview($id): void
    {
        $row = $this->repo->find((string) $id);
        if (!$row) {
            http_response_code(404);
            return;
        }
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex, nofollow');
        $this->twig('@app_eolo_catalog/detail', $this->frontendLayoutData([
            'title' => 'Vista previa privada',
            'meta_robots' => 'noindex,nofollow',
            'product' => CatalogView::products([$row], true, true, true)[0],
            'private_preview' => true,
            'catalog_design' => \App\Services\CatalogDesign::load(),
            'catalog_base' => $this->repo->config()['route_base'],
            'availability' => ProductInput::AVAILABILITY,
        ]));
    }

    public function search(): void
    {
        $list = $this->repo->listing(['q' => is_string($_GET['q'] ?? null) ? $_GET['q'] : ''], false, 1, 100);
        $this->json(['products' => array_map(static function ($row) {
            $d = json_decode($row['public_json'], true);
            return ['uuid' => $row['uuid'], 'title' => $d['title']];
        }, $list['rows'])]);
    }

    public function category(): void
    {
        $name = is_string($_POST['name'] ?? null) ? $_POST['name'] : '';
        $uuid = is_string($_POST['uuid'] ?? null) ? $_POST['uuid'] : '';
        try {
            $category = $this->repo->category($name, $uuid);
            if ($this->wantsJson()) {
                $this->json(['status'=>'success', 'category'=>$category, 'categories'=>$this->repo->categories()]);
            }
            $_SESSION['catalog_notice'] = $uuid ? 'Categoría actualizada.' : 'Categoría guardada.';
        } catch (\DomainException $e) {
            if ($this->wantsJson()) $this->json(['status'=>'error','message'=>$e->getMessage(),'errors'=>['name'=>$e->getMessage()]],422);
            $_SESSION['catalog_category_errors'][$uuid ?: 'new'] = $e->getMessage();
            $_SESSION['catalog_category_input'] = $name;
        }
        $this->redirect('?view=categories');
    }

    public function settings(): void
    {
        $this->requireRole('CLIENT_ADMIN');
        try {
            $limit = filter_var($_POST['image_limit'] ?? null, FILTER_VALIDATE_INT);
            if ($limit === false || $limit < 1 || $limit > 30) {
                throw new \DomainException('El límite debe ser un entero entre 1 y 30.');
            }
            $config = $this->repo->config();
            $config['image_limit'] = $limit;
            $config['contact_url'] = ProductInput::url($_POST['contact_url'] ?? '');
            $config['contact_label'] = mb_substr(trim(strip_tags((string) ($_POST['contact_label'] ?? ''))), 0, 80) ?: 'Consultar por este producto';
            (new AppModel())->setSettings('eolo-catalog', $config);
            (new CacheService())->clearAll();
            $_SESSION['catalog_notice'] = 'Ajustes guardados.';
        } catch (\DomainException $e) {
            $_SESSION['catalog_notice'] = $e->getMessage();
        }
        $this->redirect('?view=settings');
    }

    private function redirect(string $path = ''): never
    {
        header('Location: ' . URLROOT . '/admin/apps/eolo-catalog' . $path, true, 303);
        exit;
    }
}
