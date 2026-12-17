<?php

declare (strict_types=1);
namespace App\Services;

use App\Core\Apps\{AppManager, HookManager};
use App\Core\Router;
use App\Models\AppModel;
/** Optional source keeps installed sections readable when the app is inactive or absent. */
final class CatalogSource
{
    public static function available(): bool
    {
        if (!(new AppModel())->isActive('eolo-catalog')) {
            return false;
        }
        $ctx = (new AppManager())->context('eolo-catalog', Router::current() ?? new Router(), HookManager::instance());
        $ctx?->registerViews();
        return $ctx !== null;
    }
    public static function editor(array $refs = []): array
    {
        if (!self::available()) {
            return ['catalog_active' => false, 'catalog_options' => [], 'catalog_categories' => []];
        }
        $repo = new \App\Apps\EoloCatalog\Repository();
        $rows = array_column(array_merge($repo->listing([], false, 1, 100)['rows'], $repo->manual($refs)), null, 'uuid');
        $options = [];
        $selected = [];
        foreach ($rows as $row) {
            $data = json_decode($row[$row['state'] === 'draft' ? 'draft_json' : 'public_json'] ?? '{}', true) ?: [];
            $options[] = ['uuid' => $row['uuid'], 'title' => (string) ($data['title'] ?? ''), 'state' => (string) $row['state']];
        }
        foreach (array_merge($repo->manual($refs), $repo->manualDrafts($refs)) as $row) {
            $data = json_decode($row[$row['state'] === 'draft' ? 'draft_json' : 'public_json'] ?? '{}', true) ?: [];
            $selected[$row['uuid']] = ['uuid' => $row['uuid'], 'title' => (string) ($data['title'] ?? ''), 'state' => (string) $row['state']];
        }
        return ['catalog_active' => true, 'catalog_options' => $options, 'catalog_selected' => $selected, 'catalog_categories' => $repo->categories()];
    }
    public static function sections(array $sections, bool $includeDraftProducts = false): array
    {
        $blocks = array_filter($sections, static fn($s) => $s->type === 'product_catalog');
        if (!$blocks || !self::available()) {
            return [];
        }
        $repo = new \App\Apps\EoloCatalog\Repository();
        $groups = [];
        $all = [];
        foreach ($blocks as $section) {
            $content = (array) ($section->content ?? json_decode($section->content_json ?? '{}'));
            $settings = (array) ($section->settings ?? json_decode($section->settings_json ?? '{}'));
            $limit = max(1, min(48, (int) ($settings['limit'] ?? 12)));
            $source = $content['source'] ?? 'manual';
            $rows = match ($source) {
                'category' => empty($content['category_ref']) ? [] : $repo->listing(['category' => $content['category_ref'], 'order' => $settings['order'] ?? 'newest'], false, 1, $limit)['rows'],
                'featured' => $repo->listing(['featured' => true, 'order' => $settings['order'] ?? 'newest'], false, 1, $limit)['rows'],
                default => array_slice($repo->manual((array) ($content['product_refs'] ?? [])), 0, $limit),
            };
            if ($includeDraftProducts && $source === 'manual') {
                $draftRefs = array_values(array_diff((array) ($content['product_refs'] ?? []), array_column($rows, 'uuid')));
                $rows = array_merge($rows, $repo->manualDrafts($draftRefs));
            }
            $groups[(int) $section->id] = [$rows, $settings];
            foreach ($rows as $row) {
                $all[$row['uuid']] = $row;
            }
        }
        // Prices are projected independently per section after one batch media lookup.
        $publishedRows = array_values(array_filter($all, static fn(array $row): bool => ($row['state'] ?? '') !== 'draft'));
        $draftRows = array_values(array_filter($all, static fn(array $row): bool => ($row['state'] ?? '') === 'draft'));
        $products = \App\Apps\EoloCatalog\CatalogView::products($publishedRows);
        if ($includeDraftProducts) {
            $products = array_merge($products, \App\Apps\EoloCatalog\CatalogView::products($draftRows, true, false, true));
        }
        $map = array_column($products, null, 'uuid');
        $result = [];
        foreach ($groups as $id => [$rows, $settings]) {
            $cards = [];
            foreach ($rows as $row) {
                $card = $map[$row['uuid']];
                if (isset($settings['show_prices']) && !$settings['show_prices']) {
                    unset($card['amount'], $card['currency']);
                    $card['price_text'] = '';
                }
                $cards[] = $card;
            }
            $result[$id] = ['catalog_products' => $cards, 'catalog_url' => URLROOT . '/' . $repo->config()['route_base']];
        }
        return $result;
    }
}
