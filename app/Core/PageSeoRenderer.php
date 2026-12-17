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
namespace App\Core;

use App\Models\PageModel;

/**
 * Compiles the public HTML of a page's Page Builder sections — without the
 * layout shell (header/footer/menu) — so SeoAnalyzer can audit heading
 * hierarchy, image ALT attributes and links on dynamic pages.
 *
 * Why "sections only": the theme shell would inject its own logo image, menu
 * links and (sometimes) headings, polluting the structural counts with things
 * the editor cannot fix from the builder. We render exactly what the editor
 * owns. The only H1 a dynamic page can carry comes from the Hero section, so a
 * page without a Hero correctly surfaces a real "missing H1" warning.
 */
class PageSeoRenderer
{
    private PageModel $pages;
    private PageCompositionPresenter $presenter;

    public function __construct(?PageModel $pages = null, ?PageCompositionPresenter $presenter = null)
    {
        $this->pages     = $pages ?? new PageModel();
        $this->presenter = $presenter ?? new PageCompositionPresenter();
    }

    /**
     * Render the section HTML for a page. Returns '' on any failure so callers
     * can fall back to plain-text analysis without ever 500-ing.
     */
    public function htmlForPage(int $pageId): string
    {
        try {
            $sections = PageCompositionPresenter::flatten($this->presenter->present(
                $this->pages->getSections($pageId, false) ?: []
            ));
            if (!$sections) return '';
            return trim(TwigService::env()->render('pages/_sections_seo.twig', [
                'sections' => $sections,
            ]));
        } catch (\Throwable $e) {
            app_log('[seo] section HTML render failed for page ' . $pageId . ': ' . $e->getMessage());
            return '';
        }
    }
}
