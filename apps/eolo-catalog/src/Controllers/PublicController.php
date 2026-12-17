<?php

declare (strict_types=1);
namespace App\Apps\EoloCatalog\Controllers;

use App\Core\Controller;
use App\Apps\EoloCatalog\{Repository, CatalogView, ProductInput};
final class PublicController extends Controller
{
    public function index(): void
    {
        $repo = new Repository();
        $filters = [];
        foreach ([
            'q',
            'category',
            'size',
            'color',
        ] as $key) {
            $filters[$key] = mb_substr(is_string($_GET[$key] ?? null) ? $_GET[$key] : '', 0, 200);
        }
        $list = $repo->listing($filters, false, max(1, (int) ($_GET['page'] ?? 1)), 12);
        $links = [];
        for ($i = 1; $i <= max(1, $list['pages']); $i++) {
            $links[$i] = URLROOT . '/' . $repo->config()['route_base'] . '?' . http_build_query($filters + ['page' => $i]);
        }
        $this->twig('@app_eolo_catalog/catalog', $this->frontendLayoutData([
            'title' => 'Catálogo de productos',
            'catalog_design' => \App\Services\CatalogDesign::load(),
            'products' => CatalogView::products($list['rows']),
            'categories' => $repo->categories(),
            'filters' => $filters,
            'facets' => $repo->facets(),
            'pagination' => $list,
            'page_links' => $links,
            'catalog_base' => $repo->config()['route_base'],
        ]));
    }

    public function show($id): void
    {
        $repo = new Repository();
        $row = $repo->find((string) $id);
        if (!$row || $row['state'] !== 'published' || !$row['public_json']) {
            http_response_code(404);
            $this->twig('errors/404', $this->frontendLayoutData(['title' => 'Producto no encontrado', 'meta_robots' => 'noindex']));
            return;
        }
        $product = CatalogView::products([$row], true, true)[0];
        $this->twig('@app_eolo_catalog/detail', $this->frontendLayoutData([
            'title' => $product['title'],
            'meta_description' => $product['summary'],
            'product' => $product,
            'catalog_design' => \App\Services\CatalogDesign::load(),
            'catalog_base' => $repo->config()['route_base'],
            'availability' => ProductInput::AVAILABILITY,
        ]));
    }
}
