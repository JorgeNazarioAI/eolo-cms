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

use App\Core\Controller;
use App\Models\MenuModel;
use App\Models\PageModel;
use App\Models\UserModel;
use App\Models\AuditModel;

class MenuController extends BaseAdminController
{
    private $menuModel;

    public function __construct()
    {
        parent::__construct();
        $this->menuModel = new MenuModel();
    }

    public function index()
    {
        $this->renderMenuList(false);
    }

    public function create()
    {
        $this->requireRole('EDITOR');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $data = [
                'label' => trim($_POST['label']),
                'url' => trim($_POST['url']),
                'sort_order' => (int)$_POST['sort_order'],
                'is_active' => isset($_POST['is_active']) ? 1 : 0,
                'parent_id' => !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null,
                'page_id' => !empty($_POST['page_id']) ? (int)$_POST['page_id'] : null,
                'icon' => trim($_POST['icon'] ?? ''),
                'target_blank' => isset($_POST['target_blank']) ? 1 : 0
            ];

            if ($this->menuModel->create($data)) {
                $this->auditModel->log($this->currentUser->id, 'CREATE_MENU', 'nav_menus', null, $data);
                (new \App\Core\CacheService())->clearAll();
                header('Location: ' . URLROOT . '/admin/menu?success=1');
            } else {
                header('Location: ' . URLROOT . '/admin/menu?error=1');
            }
            exit;
        }
    }

    public function update($id)
    {
        $this->requireRole('EDITOR');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $data = [
                'label' => trim($_POST['label']),
                'url' => trim($_POST['url']),
                'sort_order' => (int)$_POST['sort_order'],
                'is_active' => isset($_POST['is_active']) ? 1 : 0,
                'parent_id' => !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null,
                'page_id' => !empty($_POST['page_id']) ? (int)$_POST['page_id'] : null,
                'icon' => trim($_POST['icon'] ?? ''),
                'target_blank' => isset($_POST['target_blank']) ? 1 : 0
            ];

            if ($this->menuModel->update($id, $data)) {
                $this->auditModel->log($this->currentUser->id, 'UPDATE_MENU', 'nav_menus', $id, $data);
                (new \App\Core\CacheService())->clearAll();
                header('Location: ' . URLROOT . '/admin/menu?success=1');
            } else {
                header('Location: ' . URLROOT . '/admin/menu?error=1');
            }
            exit;
        }
    }

    public function delete($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        if ($this->menuModel->delete($id)) {
            $this->auditModel->log($this->currentUser->id, 'DELETE_MENU', 'nav_menus', $id);
            (new \App\Core\CacheService())->clearAll();
            header('Location: ' . URLROOT . '/admin/menu?deleted=1');
        } else {
            header('Location: ' . URLROOT . '/admin/menu?error=1');
        }
        exit;
    }

    public function trash()
    {
        $this->renderMenuList(true);
    }

    /**
     * Build the parent/child tree and render the menu page (live or trash).
     * Doing this in PHP keeps the Twig template a plain list-render — no
     * `array_filter` or inline JSON encoding in the view.
     */
    private function renderMenuList(bool $isTrash): void
    {
        $menus = $this->menuModel->getAll(includeDeleted: $isTrash);

        $topLevel = [];
        $children = [];
        foreach ($menus as $m) {
            if (is_null($m->parent_id)) {
                $topLevel[] = $m;
            } else {
                $children[(int) $m->parent_id][] = $m;
            }
        }

        // Each parent carries its `children` and a `json` blob for the edit modal.
        $tree = [];
        foreach ($topLevel as $p) {
            $kids = [];
            foreach ($children[(int) $p->id] ?? [] as $c) {
                $kids[] = $this->menuRow($c);
            }
            $row = $this->menuRow($p);
            $row['children'] = $kids;
            $tree[] = $row;
        }

        $parentOptions = array_map(static fn ($m) => ['id' => (int) $m->id, 'label' => (string) $m->label], $topLevel);

        $pages = (new PageModel())->getAll();
        foreach ($pages as $page) {
            $page->public_path = PageModel::publicPath($page->slug);
        }

        $settingsModel = new \App\Models\SettingsModel();
        $menuStyle     = $settingsModel->get('menu_style');

        $this->twig('admin/menu/index', $this->adminLayoutData([
            'active_key'     => 'menu',
            'title'          => \App\Core\LanguageService::translate($isTrash ? 'menu_trash_heading' : 'menu_manager_heading'),
            'top_level'      => $tree,
            'parent_options' => $parentOptions,
            'pages'          => $pages,
            'menu_style'     => $menuStyle,
            'is_trash'       => $isTrash,
        ]));
    }

    /** Turn a raw menu row into the array Twig consumes, with a pre-serialized JSON for the edit modal. */
    private function menuRow(object $m): array
    {
        $path = (string) ($m->url ?? '');
        $href = str_starts_with($path, '/') && !str_starts_with($path, '//') ? URLROOT . $path : $path;
        $jsonPayload = json_encode([
            'id'           => (int) $m->id,
            'label'        => (string) ($m->label ?? ''),
            'url'          => (string) ($m->url ?? ''),
            'parent_id'    => $m->parent_id !== null ? (int) $m->parent_id : null,
            'page_id'      => isset($m->page_id) && $m->page_id !== null ? (int) $m->page_id : null,
            'icon'         => (string) ($m->icon ?? ''),
            'target_blank' => (int) ($m->target_blank ?? 0),
            'sort_order'   => (int) ($m->sort_order ?? 0),
            'is_active'    => (int) ($m->is_active ?? 0),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        return [
            'id'           => (int) $m->id,
            'label'        => (string) ($m->label ?? ''),
            'url'          => $path,
            'href'         => $href,
            'page_id'      => isset($m->page_id) ? (int) $m->page_id : null,
            'icon'         => (string) ($m->icon ?? ''),
            'page_title'   => (string) ($m->page_title ?? ''),
            'sort_order'   => (int) ($m->sort_order ?? 0),
            'is_active'    => (bool) ($m->is_active ?? false),
            'json'         => $jsonPayload,
        ];
    }

    public function restore($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        if ($this->menuModel->restore($id)) {
            $this->auditModel->log($this->currentUser->id, 'RESTORE_MENU', 'nav_menus', $id);
            (new \App\Core\CacheService())->clearAll();
            header('Location: ' . URLROOT . '/admin/menu?restored=1');
        } else {
            header('Location: ' . URLROOT . '/admin/menu?error=1');
        }
        exit;
    }

    public function deletePermanent($id)
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        if ($this->menuModel->permanentDelete($id)) {
            $this->auditModel->log($this->currentUser->id, 'PERMANENT_DELETE_MENU', 'nav_menus', $id);
            (new \App\Core\CacheService())->clearAll();
            header('Location: ' . URLROOT . '/admin/menu/trash?deleted_permanent=1');
        } else {
            header('Location: ' . URLROOT . '/admin/menu/trash?error=1');
        }
        exit;
    }

    public function reorder()
    {
        $this->requireRole('EDITOR');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $ids = $_POST['ids'] ?? [];
            if ($this->menuModel->reorder($ids)) {
                (new \App\Core\CacheService())->clearAll();
                echo json_encode(['status' => 'success']);
            } else {
                echo json_encode(['status' => 'error']);
            }
            exit;
        }
    }

    public function settings()
    {
        $this->requireRole('EDITOR');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $settingsModel = new \App\Models\SettingsModel();
            $mobile = array_intersect_key($_POST, \App\Services\MobileLogo::DEFAULTS);
            if ($mobile) {
                $this->requireRole('CLIENT_ADMIN');
                $errors = \App\Services\MobileLogo::errors($mobile);
                if ($errors) {
                    $message = implode(' ', $errors);
                    if ($this->wantsJson()) $this->json(['status' => 'error', 'message' => $message, 'errors' => $errors], 422);
                    $_SESSION['branding_menu_notice'] = ['error' => true, 'message' => $message, 'errors' => $errors];
                    header('Location: ' . URLROOT . '/admin/branding?tab=menu', true, 303);
                    exit;
                }
                $mobile = array_intersect_key(\App\Services\MobileLogo::settings($mobile), $mobile);
            }
            // Colors live in brand_colors (managed in /admin/branding).
            // Only the header's behavior/content fields are kept here.
            $data = [
                'bg_opacity'       => max(0, min(100, (int) ($_POST['bg_opacity'] ?? 98))),
                // Scrolled header background: 'solid' (single opacity) or
                // 'gradient' (vertical transparency fade, top→bottom). In
                // gradient mode bg_opacity is the TOP opacity and
                // bg_opacity_bottom the BOTTOM one.
                'bg_style'          => in_array($_POST['bg_style'] ?? 'solid', ['solid', 'gradient'], true)
                                      ? ($_POST['bg_style'] ?? 'solid') : 'solid',
                'bg_opacity_bottom' => max(0, min(100, (int) ($_POST['bg_opacity_bottom'] ?? 0))),
                'transition_speed' => preg_match('/^[0-9]+(\.[0-9]+)?(s|ms)$/', $_POST['transition_speed'] ?? '')
                                      ? $_POST['transition_speed'] : '0.3s',
            ];

            // ── Extended (Davana-style) multi-layer header ──────────────────
            // Icons are IconService strings (e.g. fa:solid:clock, lucide:box,
            // custom:slug): keep only the safe charset so raw POST never reaches
            // the inline markup. Text fields are stripped of HTML; the corporate
            // link URL is normalized like footer social links.
            $icon = static fn($v) => preg_match('/^[a-z0-9:_\-]{0,60}$/i', (string) ($v ?? ''))
                                   ? (string) $v : '';
            $text = static fn($v) => trim(strip_tags((string) ($v ?? '')));
            $normalizeUrl = static function ($url): string {
                $url = trim((string) ($url ?? ''));
                if ($url === '') return '';
                // Allow site-relative paths and anchors as-is; prefix bare hosts.
                if (preg_match('~^(https?://|/|#|mailto:|tel:)~i', $url)) return $url;
                return 'https://' . $url;
            };

            $data += [
                'header_layout' => in_array($_POST['header_layout'] ?? 'classic', ['classic', 'extended'], true)
                                 ? ($_POST['header_layout'] ?? 'classic') : 'classic',

                'top_bar_enabled'       => isset($_POST['top_bar_enabled']) ? 1 : 0,
                'top_bar_schedule_text' => $text($_POST['top_bar_schedule_text'] ?? ''),
                'top_bar_schedule_icon' => $icon($_POST['top_bar_schedule_icon'] ?? ''),
                'top_bar_link_text'     => $text($_POST['top_bar_link_text'] ?? ''),
                'top_bar_link_url'      => $normalizeUrl($_POST['top_bar_link_url'] ?? ''),
                'top_bar_link_icon'     => $icon($_POST['top_bar_link_icon'] ?? ''),
                'top_bar_social'        => isset($_POST['top_bar_social']) ? 1 : 0,

                'contact_card1_enabled' => isset($_POST['contact_card1_enabled']) ? 1 : 0,
                'contact_card1_title'   => $text($_POST['contact_card1_title'] ?? ''),
                'contact_card1_text'    => $text($_POST['contact_card1_text'] ?? ''),
                'contact_card1_icon'    => $icon($_POST['contact_card1_icon'] ?? ''),
                'contact_card2_enabled' => isset($_POST['contact_card2_enabled']) ? 1 : 0,
                'contact_card2_title'   => $text($_POST['contact_card2_title'] ?? ''),
                'contact_card2_text'    => $text($_POST['contact_card2_text'] ?? ''),
                'contact_card2_icon'    => $icon($_POST['contact_card2_icon'] ?? ''),

                // Middle bar logo presentation. Size clamped to 16–150px so the
                // raw value can be injected straight into the inline <style>.
                'extended_logo_size'      => max(16, min(150, (int) ($_POST['extended_logo_size'] ?? 40))),
                'extended_logo_alignment' => in_array($_POST['extended_logo_alignment'] ?? 'left', ['left', 'center'], true)
                                           ? ($_POST['extended_logo_alignment'] ?? 'left') : 'left',
                'extended_transparent_hero' => isset($_POST['extended_transparent_hero']) ? 1 : 0,

                'bottom_bar_extra_text'     => $text($_POST['bottom_bar_extra_text'] ?? ''),
                'bottom_bar_extra_icon'     => $icon($_POST['bottom_bar_extra_icon'] ?? ''),
                'bottom_bar_search_enabled' => isset($_POST['bottom_bar_search_enabled']) ? 1 : 0,

                // Scroll behavior — whitelisted; drives the public header's
                // data-scroll-behavior attribute (pure-CSS, no raw POST in markup).
                'extended_scroll_behavior'  => in_array($_POST['extended_scroll_behavior'] ?? 'sticky_navigation_only', ['sticky_navigation_only', 'sticky_all', 'sticky_middle_navigation'], true)
                                             ? ($_POST['extended_scroll_behavior'] ?? 'sticky_navigation_only') : 'sticky_navigation_only',
            ];

            $fromBranding = ($_POST['redirect_to'] ?? 'menu') === 'branding';
            $headerOnly = $fromBranding && ($_POST['settings_scope'] ?? '') === 'header';
            $newDraftVersion = null;
            try {
                if (!$headerOnly) {
                    $data += \App\Core\BrandingPresenter::sanitizeHeaderButton($_POST);
                }
                $data += $mobile;
                if ($headerOnly) {
                    $workflow = new \App\Services\DesignSystemWorkflow($settingsModel);
                    $snapshot = $workflow->currentSnapshot();
                    $proposal = $workflow->state()['draft']['proposal'] ?? $snapshot;
                    $sizeChanged = $data['extended_logo_size'] !== (int) ($proposal['brand_header_settings']['extended_logo_size'] ?? 40);
                    if ($sizeChanged || ($_POST['logo_sizing_enabled'] ?? '') === '1') {
                        $data += \App\Services\HeaderLogoSize::parse($_POST);
                    }
                    $proposal['brand_header_settings'] = array_replace(
                        $proposal['brand_header_settings'],
                        array_intersect_key($data, array_flip(\App\Services\DesignSystemWorkflow::headerSettingsKeys()))
                    );
                    $result = $workflow->saveDraft(
                        $proposal,
                        (string) ($_POST['branding_palette_version'] ?? ''),
                        (string) ($_POST['branding_draft_version'] ?? ''),
                        (int) $this->currentUser->id
                    );
                    if (!$result['ok']) throw new \DomainException('branding_conflict');
                    $newDraftVersion = (string) $result['draft']['version'];
                } elseif (!$settingsModel->patch('menu_style', $data)) {
                    throw new \RuntimeException('Could not save menu_style');
                }
            } catch (\Throwable $error) {
                app_log('[menu] ' . $error->getMessage());
                $message = \App\Core\LanguageService::translate(
                    $error instanceof \DomainException ? 'menu_header_save_conflict' : 'menu_header_save_failed'
                );
                if ($this->wantsJson()) $this->json(['status' => 'error', 'message' => $message], $error instanceof \DomainException ? 409 : 500);
                if ($fromBranding) $_SESSION['branding_menu_notice'] = ['error' => true, 'message' => $message];
                header('Location: ' . URLROOT . ($fromBranding ? '/admin/branding?tab=menu' : '/admin/menu?error=save'), true, 303);
                exit;
            }
            if (!$headerOnly) (new \App\Core\CacheService())->clearAll();
            $this->auditModel->log($this->currentUser->id, $headerOnly ? 'SAVE_HEADER_DESIGN_DRAFT' : 'UPDATE_MENU_STYLE', 'settings', null, $data);
            $message = \App\Core\LanguageService::translate($headerOnly ? 'menu_header_draft_saved' : 'menu_header_design_saved');
            if ($this->wantsJson()) $this->json(['status' => 'success', 'message' => $message, 'draft_version' => $newDraftVersion]);
            if ($fromBranding) $_SESSION['branding_menu_notice'] = ['message' => $message];
            header('Location: ' . URLROOT . ($fromBranding ? '/admin/branding?tab=menu' : '/admin/menu?success=1'), true, 303);
            exit;
        }
    }

    public function fixDb()
    {
        // DDL (ALTER TABLE) is a privileged, destructive operation: restrict it
        // to the highest role. Without this guard any authenticated user could
        // alter the schema, unlike the rest of this controller's methods.
        $this->requireRole('SUPER_ADMIN');

        $db = \App\Core\Database::getInstance();
        echo "<h3>Corrigiendo tabla nav_menus...</h3>";
        
        // created_at
        try {
            $db->query("ALTER TABLE nav_menus ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
            $db->execute();
            echo "<li>Columna `created_at` añadida.</li>";
        } catch (\Exception $e) {
            echo "<li>La columna `created_at` ya existe o no se pudo crear.</li>";
        }

        // deleted_at
        try {
            $db->query("ALTER TABLE nav_menus ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL");
            $db->execute();
            echo "<li>Columna `deleted_at` añadida.</li>";
        } catch (\Exception $e) {
            echo "<li>La columna `deleted_at` ya existe o no se pudo crear.</li>";
        }

        // page_id
        try {
            $db->query("ALTER TABLE nav_menus ADD COLUMN page_id INT DEFAULT NULL");
            $db->execute();
            $db->query("ALTER TABLE nav_menus ADD FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE SET NULL");
            $db->execute();
            echo "<li>Columna `page_id` añadida y relacionada con `pages`.</li>";
        } catch (\Exception $e) {
            echo "<li>La columna `page_id` ya existe o no se pudo crear.</li>";
        }

        // icon
        try {
            $db->query("ALTER TABLE nav_menus ADD COLUMN icon VARCHAR(50) DEFAULT NULL");
            $db->execute();
            echo "<li>Columna `icon` añadida.</li>";
        } catch (\Exception $e) {
            echo "<li>La columna `icon` ya existe.</li>";
        }

        // target_blank
        try {
            $db->query("ALTER TABLE nav_menus ADD COLUMN target_blank TINYINT(1) DEFAULT 0");
            $db->execute();
            echo "<li>Columna `target_blank` añadida.</li>";
        } catch (\Exception $e) {
            echo "<li>La columna `target_blank` ya existe.</li>";
        }

        echo "<br><a href='" . URLROOT . "/admin/menu'>Volver al Gestor de Menú</a>";
        exit;
    }
}
