<?php
namespace App\Apps\EoloSitemap\Controllers;

use App\Controllers\Admin\BaseAdminController;
use App\Core\CacheService;
use App\Models\SettingsModel;
use App\Apps\EoloSitemap\CustomUrlModel;

/**
 * Admin UI for Eolo Sitemap Manager. Extends BaseAdminController for auth, CSRF
 * and the admin chrome. The view (@app_eolo_sitemap/settings) is registered by
 * SitemapApp::register() during boot.
 *
 * Restricted to SUPER_ADMIN — the Apps section is super-admin only, matching
 * the sidebar visibility in adminLayoutData().
 */
class SitemapAdminController extends BaseAdminController
{
    private function model(): CustomUrlModel
    {
        return new CustomUrlModel();
    }

    public function index(): void
    {
        $this->requireRole('SUPER_ADMIN');

        $model = $this->model();
        $cache = new CacheService();
        $cached = $cache->get(CustomUrlModel::CACHE_KEY) !== false;

        $seo = (new SettingsModel())->get('seo');
        $robotsTxt = is_object($seo) ? (string) ($seo->robots_txt ?? '') : '';

        $this->twig('@app_eolo_sitemap/settings', $this->adminLayoutData([
            'active_key'   => 'app.eolo-sitemap',
            'title'        => $this->tr('sitemap_title'),
            'stats'        => $model->stats(),
            'custom_urls'  => $model->all(),
            'cache_warm'   => $cached,
            'sitemap_url'  => rtrim(URLROOT, '/') . '/sitemap.xml',
            'robots_url'   => rtrim(URLROOT, '/') . '/robots.txt',
            'robots_txt'   => $robotsTxt,
            'flash'        => $_SESSION['eolo_sitemap_flash'] ?? null,
        ]));
        unset($_SESSION['eolo_sitemap_flash']);
    }

    public function addCustom(): void
    {
        $this->requireRole('SUPER_ADMIN');
        $this->requirePost();

        $loc  = trim((string) ($_POST['loc'] ?? ''));
        $freq = (string) ($_POST['changefreq'] ?? 'monthly');
        $prio = (float) ($_POST['priority'] ?? 0.5);

        $ok = $this->model()->add($loc, $freq, $prio);
        if ($ok) {
            (new CacheService())->delete(CustomUrlModel::CACHE_KEY);
        }
        $this->flash($this->tr($ok ? 'sitemap_url_added' : 'sitemap_url_invalid'), $ok ? 'ok' : 'error');
        $this->back();
    }

    public function deleteCustom(): void
    {
        $this->requireRole('SUPER_ADMIN');
        $this->requirePost();

        $id = (int) ($_POST['id'] ?? 0);
        $ok = $id > 0 && $this->model()->delete($id);
        if ($ok) {
            (new CacheService())->delete(CustomUrlModel::CACHE_KEY);
        }
        $this->flash($this->tr($ok ? 'sitemap_url_deleted' : 'sitemap_url_delete_failed'), $ok ? 'ok' : 'error');
        $this->back();
    }

    public function import(): void
    {
        $this->requireRole('SUPER_ADMIN');
        $this->requirePost();

        $raw = (string) ($_POST['bulk'] ?? '');
        // Optional uploaded file takes precedence when present.
        if (!empty($_FILES['bulk_file']['tmp_name']) && is_uploaded_file($_FILES['bulk_file']['tmp_name'])) {
            $raw = (string) file_get_contents($_FILES['bulk_file']['tmp_name']);
        }

        $res = $this->model()->import($raw);
        if ($res['added'] > 0) {
            (new CacheService())->delete(CustomUrlModel::CACHE_KEY);
        }
        $this->flash(
            str_replace(['{added}', '{skipped}'], [(string) $res['added'], (string) $res['skipped']], $this->tr('sitemap_import_result')),
            $res['added'] > 0 ? 'ok' : 'error'
        );
        $this->back();
    }

    /**
     * Save the robots.txt body. Stored under seo.robots_txt (same key the core
     * RobotsController reads), preserving the rest of the seo settings. Plain
     * text — tags stripped, capped at 5000 chars — never htmlspecialchars'd, as
     * entities would corrupt the text/plain response.
     */
    public function saveRobots(): void
    {
        $this->requireRole('SUPER_ADMIN');
        $this->requirePost();

        $settings = new SettingsModel();
        $existing = $settings->get('seo');
        $seoData  = is_object($existing) ? (array) $existing : (is_array($existing) ? $existing : []);

        $robots = strip_tags((string) ($_POST['robots_txt'] ?? ''));
        $seoData['robots_txt'] = mb_substr(trim($robots), 0, 5000);
        $settings->set('seo', $seoData);

        $this->flash($this->tr('sitemap_robots_saved'), 'ok');
        $this->back();
    }

    /**
     * AJAX: purge the sitemap cache. The next public hit on /sitemap.xml
     * rebuilds it lazily. Returns JSON for the settings page button.
     */
    public function clearCache(): void
    {
        $this->requireRole('SUPER_ADMIN');
        $this->requirePost();

        (new CacheService())->delete(CustomUrlModel::CACHE_KEY);

        header('Content-Type: application/json');
        echo json_encode([
            'status'  => 'ok',
            'message' => $this->tr('sitemap_cache_purged'),
        ]);
        exit;
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function flash(string $msg, string $type = 'ok'): void
    {
        $_SESSION['eolo_sitemap_flash'] = ['msg' => $msg, 'type' => $type];
    }

    private function back(): void
    {
        header('Location: ' . URLROOT . '/admin/apps/eolo-sitemap');
        exit;
    }

    private function tr(string $key): string
    {
        return \App\Core\LanguageService::translate($key);
    }
}
