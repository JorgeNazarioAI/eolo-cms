<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use App\Core\PageCompositionContract;

/** Small, local and reviewed starter catalog. It never downloads resources. */
final class GuidedSiteRecipeCatalog
{
    public const VERSION = 1;
    public const PROVENANCE = 'Receta inicial original de Eolo Web, preparada para ensayo local.';
    public const LICENSE = 'Contenido estructural propio; sin imágenes ni recursos externos incluidos.';

    private const COPY = [
        'es' => [
            'professional-services' => ['name' => 'Servicios profesionales', 'description' => 'Sitio base para presentar una empresa de servicios, sus áreas de trabajo y un canal de contacto.', 'home' => 'Inicio', 'services' => 'Servicios', 'contact' => 'Contacto', 'goal' => 'Comparte información verificada sobre el objetivo del negocio.', 'service_pending' => '[Completar servicio]', 'service_text' => '[Descripción pendiente de verificar.]', 'contact_pending' => '[Completa y verifica los datos de contacto antes de publicar.]'],
            'commerce-catalog' => ['name' => 'Comercio con catálogo', 'description' => 'Sitio base con portada, catálogo y consulta comercial. Los productos se crean como borradores sin precio ni imágenes.', 'home' => 'Inicio', 'catalog' => 'Catálogo', 'contact' => 'Consulta comercial', 'goal' => 'Consulta el catálogo y solicita información comercial.', 'product_pending' => '[Producto ficticio de ensayo]', 'product_text' => '[Ejemplo sin precio ni imagen. Sustituir por información aprobada.]', 'contact_pending' => '[Completa y verifica los datos de contacto antes de publicar.]'],
            'industrial-company' => ['name' => 'Empresa industrial', 'description' => 'Sitio base para presentar soluciones, proyectos de ejemplo y un canal de contacto.', 'home' => 'Inicio', 'solutions' => 'Soluciones', 'projects' => 'Proyectos', 'contact' => 'Contacto', 'goal' => 'Presenta soluciones industriales con información revisada.', 'solution_pending' => '[Solución pendiente]', 'project_pending' => '[Proyecto ficticio de ensayo]', 'item_text' => '[Ejemplo ficticio. Completa y verifica los datos.]', 'contact_pending' => '[Completa y verifica los datos de contacto antes de publicar.]'],
        ],
        'en' => [
            'professional-services' => ['name' => 'Professional services', 'description' => 'Starter site for a services business, its areas of work and a contact channel.', 'home' => 'Home', 'services' => 'Services', 'contact' => 'Contact', 'goal' => 'Share verified information about the business goal.', 'service_pending' => '[Complete a service]', 'service_text' => '[Description pending verification.]', 'contact_pending' => '[Complete and verify contact details before publishing.]'],
            'commerce-catalog' => ['name' => 'Commerce catalog', 'description' => 'Starter site with a home page, catalog and commercial inquiry. Products are drafts without prices or images.', 'home' => 'Home', 'catalog' => 'Catalog', 'contact' => 'Commercial inquiry', 'goal' => 'Browse the catalog and request commercial information.', 'product_pending' => '[Fictional test product]', 'product_text' => '[Example without price or image. Replace with approved information.]', 'contact_pending' => '[Complete and verify contact details before publishing.]'],
            'industrial-company' => ['name' => 'Industrial company', 'description' => 'Starter site for solutions, sample projects and a contact channel.', 'home' => 'Home', 'solutions' => 'Solutions', 'projects' => 'Projects', 'contact' => 'Contact', 'goal' => 'Present industrial solutions using reviewed information.', 'solution_pending' => '[Solution pending]', 'project_pending' => '[Fictional test project]', 'item_text' => '[Fictional example. Complete and verify details.]', 'contact_pending' => '[Complete and verify contact details before publishing.]'],
        ],
        'pt' => [
            'professional-services' => ['name' => 'Serviços profissionais', 'description' => 'Site inicial para apresentar uma empresa de serviços, suas áreas de atuação e um canal de contato.', 'home' => 'Início', 'services' => 'Serviços', 'contact' => 'Contato', 'goal' => 'Compartilhe informações verificadas sobre o objetivo do negócio.', 'service_pending' => '[Completar serviço]', 'service_text' => '[Descrição pendente de verificação.]', 'contact_pending' => '[Complete e verifique os dados de contato antes de publicar.]'],
            'commerce-catalog' => ['name' => 'Comércio com catálogo', 'description' => 'Site inicial com página inicial, catálogo e consulta comercial. Os produtos são rascunhos sem preço ou imagem.', 'home' => 'Início', 'catalog' => 'Catálogo', 'contact' => 'Consulta comercial', 'goal' => 'Consulte o catálogo e solicite informações comerciais.', 'product_pending' => '[Produto fictício de teste]', 'product_text' => '[Exemplo sem preço ou imagem. Substitua por informações aprovadas.]', 'contact_pending' => '[Complete e verifique os dados de contato antes de publicar.]'],
            'industrial-company' => ['name' => 'Empresa industrial', 'description' => 'Site inicial para apresentar soluções, projetos de exemplo e um canal de contato.', 'home' => 'Início', 'solutions' => 'Soluções', 'projects' => 'Projetos', 'contact' => 'Contato', 'goal' => 'Apresente soluções industriais com informações revisadas.', 'solution_pending' => '[Solução pendente]', 'project_pending' => '[Projeto fictício de teste]', 'item_text' => '[Exemplo fictício. Complete e verifique os dados.]', 'contact_pending' => '[Complete e verifique os dados de contato antes de publicar.]'],
        ],
    ];

    public function catalog(string $language, array $activeApps = []): array
    {
        $language = in_array($language, ['es', 'en', 'pt'], true) ? $language : 'es';
        $out = [];
        foreach (array_keys(self::COPY[$language]) as $id) {
            $definition = self::definition($id);
            $copy = self::COPY[$language][$id];
            $catalogActive = in_array('eolo-catalog', $activeApps, true);
            $components = array_map(static function (array $section) use ($id, $catalogActive): string {
                return $id === 'commerce-catalog' && $section['kind'] === 'catalog' && !$catalogActive
                    ? 'product_gallery'
                    : $section['type'];
            }, $definition['sections']);
            $out[] = [
                'id' => $id,
                'version' => self::VERSION,
                'name' => $copy['name'],
                'description' => $copy['description'],
                'sector' => $definition['sector'],
                'language' => $language,
                'languages' => ['es', 'en', 'pt'],
                'page_count' => count($definition['pages']),
                'pages' => array_values(array_map(static fn (array $page): string => $copy[$page['key']], $definition['pages'])),
                'required_apps' => [],
                'optional_apps' => $id === 'commerce-catalog' ? ['eolo-catalog'] : [],
                'app_availability' => ['eolo-catalog' => $catalogActive],
                'components' => array_values(array_unique($components)),
                'composition_contract' => PageCompositionContract::VERSION,
                'provenance' => self::PROVENANCE,
                'license' => self::LICENSE,
                'preview' => $this->preview($id, $copy),
            ];
        }
        return $out;
    }

    public function get(string $id): ?array
    {
        if (!isset(self::COPY['es'][$id])) return null;
        return self::definition($id);
    }

    public function buildPlan(string $id, array $brief, bool $catalogActive): array
    {
        $definition = $this->get($id);
        if (!$definition) throw new \DomainException('La receta ya no está disponible.');
        $lang = $brief['language'];
        $copy = self::COPY[$lang][$id];
        $pages = [];
        foreach ($definition['pages'] as $pageSpec) {
            $pageKey = $pageSpec['key'];
            $title = $copy[$pageKey];
            $slug = $pageSpec['slugs'][$lang];
            $sections = [];
            foreach ($definition['sections'] as $index => $sectionSpec) {
                if ($sectionSpec['page'] !== $pageKey) continue;
                $type = $sectionSpec['type'];
                $content = [];
                $origins = [];
                $warnings = [];
                if ($sectionSpec['kind'] === 'hero') {
                    $content = ['h1' => $brief['business_name'], 'subtitle' => $brief['objective'], 'cta_text' => ''];
                    $origins = ['h1' => 'brief', 'subtitle' => 'brief'];
                } elseif ($sectionSpec['kind'] === 'services') {
                    $items = $brief['services'] ?: [$copy['service_pending']];
                    $cards = [];
                    foreach ($items as $item) $cards[] = ['title' => $item, 'text' => $copy['service_text']];
                    $content = ['title' => $title, 'subtitle' => $copy['goal'], 'cards' => $cards];
                    $origins = ['title' => 'recipe', 'subtitle' => 'recipe', 'cards' => $brief['services'] ? 'brief_plus_placeholder' : 'placeholder'];
                    if (!$brief['services']) $warnings[] = $copy['service_text'];
                } elseif ($sectionSpec['kind'] === 'catalog') {
                    if ($catalogActive) {
                        $type = 'product_catalog';
                        $content = ['title' => $title, 'description' => $copy['goal']];
                    } else {
                        $type = 'product_gallery';
                        $content = ['title' => $title, 'subtitle' => $copy['goal'], 'products' => []];
                        for ($i = 0; $i < 3; $i++) $content['products'][] = ['title' => $copy['product_pending'] . ' ' . ($i + 1), 'description' => $copy['product_text'], 'features' => []];
                        $warnings[] = 'La App Catálogo no está activa; se usará la galería del núcleo hasta que la App esté disponible.';
                    }
                    $origins = ['title' => 'recipe', 'description' => 'recipe', 'subtitle' => 'recipe', 'products' => 'placeholder'];
                } elseif ($sectionSpec['kind'] === 'solutions' || $sectionSpec['kind'] === 'projects') {
                    $isSolutions = $sectionSpec['kind'] === 'solutions';
                    $itemTitle = $isSolutions ? $copy['solution_pending'] : $copy['project_pending'];
                    $content = ['title' => $title, 'subtitle' => $copy['goal'], 'cards' => [
                        ['title' => $itemTitle . ' 1', 'text' => $copy['item_text']],
                        ['title' => $itemTitle . ' 2', 'text' => $copy['item_text']],
                    ]];
                    $origins = ['title' => 'recipe', 'subtitle' => 'recipe', 'cards' => 'placeholder'];
                    $warnings[] = $copy['item_text'];
                } elseif ($sectionSpec['kind'] === 'contact') {
                    $content = ['title' => $title, 'subtitle' => $copy['contact_pending']];
                    $origins = ['title' => 'recipe', 'subtitle' => 'placeholder'];
                    if ($brief['contact_email'] || $brief['contact_phone'] || $brief['contact_website'] || $brief['location']) {
                        $warnings[] = 'Se aportaron datos de contacto; se mantienen privados hasta que se confirmen para el borrador.';
                    } else {
                        $warnings[] = $copy['contact_pending'];
                    }
                }
                $sections[] = [
                    'section_key' => $pageKey . '-section-' . (count($sections) + 1),
                    'type' => $type,
                    'content' => $content,
                    'settings' => [],
                    'origins' => $origins,
                    'warnings' => $warnings,
                ];
            }
            $pages[] = ['page_key' => $pageKey, 'title' => $title, 'slug' => $slug, 'sections' => $sections, 'warnings' => []];
        }
        return ['schema_version' => GuidedSiteContract::SCHEMA_VERSION, 'composition_contract' => PageCompositionContract::VERSION, 'pages' => $pages, 'identity_variant' => ''];
    }

    private function preview(string $id, array $copy): array
    {
        $definition = self::definition($id);
        return [
            'pages' => array_map(static fn (array $page): array => ['key' => $page['key'], 'title' => $copy[$page['key']], 'slug' => $page['slugs']], $definition['pages']),
            'components' => array_values(array_unique(array_column(array_filter($definition['sections'], static fn (array $s): bool => $s['page'] !== ''), 'type'))),
        ];
    }

    private static function definition(string $id): array
    {
        $page = static fn (string $key, string $es, string $en, string $pt): array => ['key' => $key, 'slugs' => ['es' => $es, 'en' => $en, 'pt' => $pt]];
        return match ($id) {
            'professional-services' => [
                'sector' => 'services',
                'pages' => [$page('home', 'inicio', 'home', 'inicio'), $page('services', 'servicios', 'services', 'servicos'), $page('contact', 'contacto', 'contact', 'contato')],
                'sections' => [['page' => 'home', 'type' => 'hero', 'kind' => 'hero'], ['page' => 'services', 'type' => 'cards_grid', 'kind' => 'services'], ['page' => 'contact', 'type' => 'contact_form', 'kind' => 'contact']],
            ],
            'commerce-catalog' => [
                'sector' => 'commerce',
                'pages' => [$page('home', 'inicio', 'home', 'inicio'), $page('catalog', 'catalogo', 'catalog', 'catalogo'), $page('contact', 'contacto', 'contact', 'contato')],
                'sections' => [['page' => 'home', 'type' => 'hero', 'kind' => 'hero'], ['page' => 'catalog', 'type' => 'product_catalog', 'kind' => 'catalog'], ['page' => 'contact', 'type' => 'contact_form', 'kind' => 'contact']],
            ],
            'industrial-company' => [
                'sector' => 'industrial',
                'pages' => [$page('home', 'inicio', 'home', 'inicio'), $page('solutions', 'soluciones', 'solutions', 'solucoes'), $page('projects', 'proyectos', 'projects', 'projetos'), $page('contact', 'contacto', 'contact', 'contato')],
                'sections' => [['page' => 'home', 'type' => 'hero', 'kind' => 'hero'], ['page' => 'solutions', 'type' => 'cards_grid', 'kind' => 'solutions'], ['page' => 'projects', 'type' => 'cards_grid', 'kind' => 'projects'], ['page' => 'contact', 'type' => 'contact_form', 'kind' => 'contact']],
            ],
            default => throw new \DomainException('La receta ya no está disponible.'),
        };
    }
}
