<?php
namespace App\Apps\EoloIndexNow;

use App\Core\Apps\AbstractApp;
use App\Core\Apps\AppContext;

/**
 * Eolo IndexNow — SEO Auto-Indexer App.
 *
 * Automatically submits published pages/posts to IndexNow (Bing/Yandex)
 * and Google Indexing API.
 */
final class IndexNowApp extends AbstractApp
{
    public function register(AppContext $ctx): void
    {
        // 1. Register views namespace @app_eolo_indexnow
        $ctx->registerViews();

        // 2. Fetch/seed settings (Verification Key)
        $settings = $ctx->settings();
        if (!$settings || empty($settings->key)) {
            $newKey = bin2hex(random_bytes(16));
            $settingsData = [
                'key' => $newKey,
                'auto_pages' => true,
                'auto_posts' => true,
                'exclude_noindex' => true,
            ];
            $ctx->saveSettings($settingsData);
            $key = $newKey;
            $autoPages = true;
            $autoPosts = true;
            $excludeNoindex = true;
        } else {
            $key = $settings->key;
            $autoPages = !empty($settings->auto_pages);
            $autoPosts = !empty($settings->auto_posts);
            $excludeNoindex = !empty($settings->exclude_noindex);
        }

        // 3. Register route for verification key. IndexNow requires a text
        //    file named {key}.txt on root, containing the key string.
        $ctx->router->add($key . '.txt', 'App\Apps\EoloIndexNow\Controllers\VerificationController@index');
        $ctx->router->add('admin/apps/eolo-indexnow/logs', 'App\Apps\EoloIndexNow\Controllers\LogsController@index');
        $ctx->router->add('admin/apps/eolo-indexnow/ping', 'App\Apps\EoloIndexNow\Controllers\LogsController@ping');

        // 4. Hook page.saved
        if ($autoPages) {
            $ctx->hooks->addAction('page.saved', function (int $id, string $action, array $data) use ($ctx, $excludeNoindex) {
                if (($data['status'] ?? '') === 'PUBLISHED') {
                    if ($excludeNoindex) {
                        $db = \App\Core\Database::getInstance();
                        $db->query("SELECT robots_index FROM seo_meta WHERE entity_type = 'page' AND entity_id = :id");
                        $db->bind(':id', $id);
                        $row = $db->single();
                        if ($row && isset($row->robots_index) && (int) $row->robots_index === 0) {
                            return; // skip noindex
                        }
                    }
                    $url = (defined('URLROOT') ? URLROOT : '') . '/' . $data['slug'];
                    Submitter::submit($url, 'page', $id, $ctx);
                }
            });
        }

        // 5. Hook post.saved
        if ($autoPosts) {
            $ctx->hooks->addAction('post.saved', function (int $id, string $action, array $data) use ($ctx, $excludeNoindex) {
                if (($data['status'] ?? '') === 'published') {
                    if ($excludeNoindex) {
                        $db = \App\Core\Database::getInstance();
                        $db->query("SELECT robots_index FROM seo_meta WHERE entity_type = 'post' AND entity_id = :id");
                        $db->bind(':id', $id);
                        $row = $db->single();
                        if ($row && isset($row->robots_index) && (int) $row->robots_index === 0) {
                            return; // skip noindex
                        }
                    }
                    $url = (defined('URLROOT') ? URLROOT : '') . '/blog/' . $data['slug'];
                    Submitter::submit($url, 'post', $id, $ctx);
                }
            });
        }
    }

    public function onInstall(AppContext $ctx): void
    {
        if ($ctx->settings() === null) {
            $ctx->saveSettings([
                'key' => bin2hex(random_bytes(16)),
                'auto_pages' => true,
                'auto_posts' => true,
                'exclude_noindex' => true,
            ]);
        }
    }
}
