<?php
namespace App\Apps\EoloSeo;

use App\Core\Apps\AbstractApp;
use App\Core\Apps\AppContext;

/**
 * Eolo SEO — App "fachada".
 *
 * Reubica las herramientas SEO bajo la categoría "Apps" del sidebar admin. NO
 * mueve el motor SEO: los meta tags, el middleware de redirecciones 301, el
 * sitemap/robots y el logging de 404 siguen viviendo en el núcleo y se ejecutan
 * en cada visita pública. Esta App solo registra los enlaces de menú a las
 * pantallas de gestión (que ya existen en el core), de modo que desactivarla
 * únicamente oculta el menú — el SEO del sitio público sigue intacto.
 *
 * Los items se inyectan vía el filtro 'admin.sidebar.sections', que solo se
 * dispara al construir el sidebar del admin; por eso el conteo de 404 (una
 * consulta a BD) se calcula de forma perezosa dentro del filtro y no penaliza
 * las peticiones del frontend.
 */
final class EoloSeoApp extends AbstractApp
{
    public const SLUG = 'eolo-seo';

    public function register(AppContext $ctx): void
    {
        $ctx->registerViews();

        // 1. Un solo botón en la sección de Apps del sidebar
        $ctx->sidebarItem([
            'key'     => 'app.eolo-seo',
            'label'   => 'SEO',
            'icon'    => 'gauge',
            'url'     => $ctx->url('admin/apps/eolo-seo'),
            'tooltip' => 'Panel centralizado de herramientas SEO',
        ]);

        // 2. Ruta principal del panel de control
        $ctx->router->add('admin/apps/eolo-seo', 'App\Apps\EoloSeo\Controllers\SeoAdminController@index');
    }
}
