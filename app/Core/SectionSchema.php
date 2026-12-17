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

use App\Services\BrandColorLibrary;

/**
 * Write-time schema validation for page-builder sections.
 *
 * The SectionPresenter already sanitizes every value at RENDER time (defense
 * in depth), but that only protects the public page — the raw garbage still
 * lands in the DB. This class blinds the database itself: it normalizes the
 * typed/enumerated settings before they are persisted, so a hand-crafted Fetch
 * request that sets e.g. blur_px=9999 or overlay_opacity="rm -rf" cannot store
 * an out-of-contract value.
 *
 * Design rules:
 *   - CONSERVATIVE: only keys that ARE present are touched. We never inject
 *     defaults the editor didn't send, because an absent key is a valid
 *     "use the CSS default" signal the presenter already honors.
 *   - Unknown keys pass through untouched. Section forms post many free-text
 *     content fields; whitelisting every one of them would be brittle.
 *   - Returns field errors for required content and invalid custom text colors.
 *     Other visual settings are normalized.
 */
class SectionSchema
{
    public const HERO_BLUR_MAX = 20;
    public const CINEMATIC_HERO_BLUR_MAX = 50;

    public const CATALOG = [
        ['value' => 'hero',              'icon' => 'image',              'label' => 'Hero',                         'category' => 'clave',      'desc' => 'Portada de impacto con título, texto y fondo destacado.'],
        ['value' => 'two_column',        'icon' => 'columns',            'label' => 'Dos Columnas',                 'category' => 'estructura', 'desc' => 'Texto e imagen enfrentados (cultura, empresa, valores).'],
        ['value' => 'cards_grid',        'icon' => 'grid',               'label' => 'Grilla de Tarjetas',           'category' => 'galerias',   'desc' => 'Bloques con icono, título y texto para destacar pilares.'],
        ['value' => 'people_two_column', 'icon' => 'users',              'label' => 'Personas / Equipo',            'category' => 'clave',      'desc' => 'Presenta al equipo o capital humano en dos columnas.'],
        ['value' => 'cinematic_hero',    'icon' => 'sparkles',           'label' => 'Portada Animada',              'category' => 'clave',      'desc' => 'Portada premium con tipografía personalizable, textos con animación de entrada secuencial y botón CTA a medida.'],
        ['value' => 'hero_animated',     'icon' => 'sparkles',           'label' => 'Hero Animado',                 'category' => 'clave',      'desc' => 'Portada animada con fondo de imagen, tipografía personalizada, textos con animación y botón CTA editable.'],
        ['value' => 'news_grid',         'icon' => 'newspaper',          'label' => 'Entradas del Blog',            'category' => 'galerias',   'desc' => 'Muestra de forma automática las últimas entradas publicadas en el Blog.'],
        ['value' => 'logo_carousel',     'icon' => 'gallery-horizontal', 'label' => 'Carrusel de Logos',            'category' => 'galerias',   'desc' => 'Marquesina infinita de logos de marcas o clientes.'],
        ['value' => 'image_gallery',     'icon' => 'images',             'label' => 'Galería de Imágenes',          'category' => 'galerias',   'desc' => 'Grilla de fotos con lightbox a pantalla completa.'],
        ['value' => 'product_catalog', 'icon' => 'store', 'label' => 'Catálogo de productos', 'category' => 'galerias', 'desc' => 'Productos reutilizables de la app Catálogo de productos.'],
        ['value' => 'product_gallery',   'icon' => 'shopping-bag',       'label' => 'Galería de Productos',         'category' => 'galerias',   'desc' => 'Catálogo visual de productos con imagen, precio, moneda y características (sin carrito).'],
        ['value' => 'pricing_table',     'icon' => 'badge-dollar-sign',  'label' => 'Planes y precios',              'category' => 'clave',      'desc' => 'Planes con precio, periodo, prestaciones y llamada a la acción.'],
        ['value' => 'rich_content',      'icon' => 'code',               'label' => 'Contenido HTML',               'category' => 'contenido',  'desc' => 'Bloque libre de HTML para casos avanzados.'],
        ['value' => 'banner_cta',        'icon' => 'megaphone',          'label' => 'Banner / Llamado a la Acción', 'category' => 'clave',      'desc' => 'Franja de cierre con titular y botones de acción.'],
        ['value' => 'contact_form',      'icon' => 'mail',               'label' => 'Formulario de Contacto',       'category' => 'contenido',  'desc' => 'Formulario de contacto que envía por email.'],
        ['value' => 'custom_form',       'icon' => 'list-checks',        'label' => 'Formulario Personalizado',     'category' => 'contenido',  'desc' => 'Inserta un formulario creado en el constructor de forms.'],
        ['value' => 'accordion',         'icon' => 'list-collapse',      'label' => 'Acordeón / FAQ',               'category' => 'contenido',  'desc' => 'Preguntas y respuestas desplegables, con imagen lateral opcional.'],
    ];

    /** Historical template identifiers keep their stored value. */
    public const ALIASES = [
        'features_grid' => 'cards_grid',
        'gallery' => 'image_gallery',
        'testimonials' => 'cards_grid',
        'faq' => 'accordion',
        'rich_text' => 'rich_content',
    ];

    private const RIGHT_MEDIA_ALIASES = ['right_image_id', 'image_id'];
    private const BACKGROUND_MEDIA_ALIASES = ['background_image_id', 'bg_image_id'];
    private const LAYOUT_FORMS = [
        'header' => 'admin/pages/sections/header_form.twig',
        'footer' => 'admin/pages/sections/footer_form.twig',
        'layout_row' => 'admin/pages/sections/layout_row_form.twig',
    ];
    private const SECTION_RESOURCES = [
        'image_gallery' => [
            'style' => 'css/section-gallery.css',
            'script' => 'js/section-gallery.js',
            'markup' => 'sections/_gallery_dialog.twig',
        ],
    ];
    private const CONTRACTS = [
        'hero' => [
            'schema_version' => 1,
            'required' => ['h1' => 'El título principal es obligatorio para la sección Hero.'],
            'proposal_text_fields' => ['h1', 'subtitle', 'cta_text'],
            'proposal_media_fields' => ['background_media_id'],
            'proposal_settings_fields' => ['min_height_px', 'mobile_min_height_px', 'content_max_width_px', 'padding_top_px', 'padding_bottom_px', 'spacing'],
            'content_aliases' => [
                'background_media_id' => self::BACKGROUND_MEDIA_ALIASES,
                'background_video_id' => ['video_id'],
            ],
            'pixel_ranges' => [
                'min_height_px' => [240, 2000], 'mobile_min_height_px' => [0, 1400],
                'content_max_width_px' => [280, 1600], 'vertical_offset_px' => [-600, 600],
                'padding_top_px' => [0, 500], 'padding_bottom_px' => [0, 500],
            ],
        ],
        'two_column' => [
            'schema_version' => 1,
            'required' => [],
            'proposal_text_fields' => ['left_title'],
            'proposal_media_fields' => ['right_media_id'],
            'content_aliases' => ['right_media_id' => self::RIGHT_MEDIA_ALIASES],
            'pixel_ranges' => [],
        ],
        'hero_animated' => ['required' => ['h1' => 'El título principal es obligatorio para la sección Portada Animada.'], 'proposal_text_fields' => ['h1', 'subtitle'], 'content_aliases' => ['background_media_id' => self::BACKGROUND_MEDIA_ALIASES]],
        'cinematic_hero' => ['required' => ['h1' => 'El título principal es obligatorio para la sección Portada Animada.'], 'proposal_text_fields' => ['h1', 'subtitle'], 'content_aliases' => ['background_media_id' => self::BACKGROUND_MEDIA_ALIASES]],
        'cards_grid' => ['proposal_text_fields' => ['title', 'subtitle']],
        'people_two_column' => ['proposal_text_fields' => ['left_title'], 'content_aliases' => ['left_media_id' => ['left_image_id', 'image_id']]],
        'news_grid' => ['proposal_text_fields' => ['title', 'subtitle']],
        'logo_carousel' => ['proposal_text_fields' => ['title', 'subtitle']],
        'image_gallery' => ['proposal_text_fields' => ['title', 'subtitle']],
        'product_catalog' => ['proposal_text_fields' => ['title', 'subtitle']],
        'product_gallery' => ['proposal_text_fields' => ['title', 'subtitle']],
        'pricing_table' => ['schema_version' => 1, 'proposal_text_fields' => ['title', 'subtitle']],
        'rich_content' => [],
        'banner_cta' => ['content_aliases' => ['background_media_id' => self::BACKGROUND_MEDIA_ALIASES]],
        'contact_form' => ['proposal_text_fields' => ['title', 'subtitle']],
        'custom_form' => [],
        'accordion' => ['proposal_text_fields' => ['title', 'subtitle'], 'content_aliases' => ['right_media_id' => self::RIGHT_MEDIA_ALIASES]],
    ];
    private const CONTRACT_DEFAULTS = [
        'schema_version' => 1, 'required' => [], 'proposal_text_fields' => [], 'proposal_media_fields' => [], 'proposal_settings_fields' => [],
        'content_aliases' => [], 'pixel_ranges' => [],
    ];
    private static array $appDefinitions = [];
    private static array $appSectionSchemas = [];
    private static array $appRegistrationDiagnostics = [];
    private const TWO_COLUMN_TEXT_COLOR_ERRORS = [
        'title_color' => 'Introduce un color hexadecimal para el título, por ejemplo #155AA6.',
        'body_color' => 'Introduce un color hexadecimal para la descripción, por ejemplo #3D6286.',
    ];

    public static function canonicalType(string $type): string
    {
        return self::ALIASES[$type] ?? $type;
    }

    public static function isOffered(string $type): bool
    {
        return isset(self::definitions()[$type]);
    }

    public static function isKnown(string $type): bool
    {
        return self::isOffered(self::canonicalType($type)) || isset(self::LAYOUT_FORMS[$type]);
    }

    /** Opaque App type names are safe to preserve even while their provider is absent. */
    public static function isPersistable(string $type): bool
    {
        return self::isKnown($type) || self::isOpaqueAppType($type);
    }

    public static function isOpaqueAppType(string $type): bool
    {
        return strlen($type) <= 64
            && preg_match('/\Aapp_[a-z0-9]+(?:-[a-z0-9]+)*_[a-z][a-z0-9_]{0,39}\z/', $type) === 1;
    }

    public static function knownTypes(): array
    {
        return array_merge(array_keys(self::definitions()), array_keys(self::LAYOUT_FORMS), array_keys(self::ALIASES));
    }

    /** Definitions are server-owned: persisted types or imports cannot supply template paths. */
    public static function definitions(): array
    {
        static $definitions = null;
        if ($definitions === null) {
            $definitions = [];
            foreach (self::CATALOG as $entry) {
                $type = $entry['value'];
                $definitions[$type] = $entry + [
                    'public_template' => 'sections/' . $type . '.twig',
                    'editor_template' => 'admin/pages/sections/' . $type . '_form.twig',
                    'aliases' => array_keys(self::ALIASES, $type, true),
                    'app' => $type === 'product_catalog' ? 'eolo-catalog' : null,
                    'container_compatible' => true,
                    'contract' => self::CONTRACTS[$type] + self::CONTRACT_DEFAULTS,
                    'resources' => self::SECTION_RESOURCES[$type] ?? [],
                ];
            }
        }
        return self::$appDefinitions ? $definitions + self::$appDefinitions : $definitions;
    }

    public static function definition(string $type): ?array
    {
        return self::definitions()[self::canonicalType($type)] ?? null;
    }

    /** Narrow compatibility adapter retained for existing Apps. */
    public static function registerAppRichContent(string $app, string $name, string $label, string $description): string
    {
        $type = "app_{$app}_{$name}";
        if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $app)
            || !preg_match('/\A[a-z][a-z0-9_]*\z/', $name) || strlen($type) > 64
            || trim($label) === '' || isset(self::definitions()[$type])) {
            throw new \InvalidArgumentException('Definición de sección de App inválida o duplicada.');
        }
        $base = self::definitions()['rich_content'];
        self::$appDefinitions[$type] = array_replace($base, [
            'value' => $type, 'label' => $label, 'desc' => $description, 'app' => $app,
            'adapter' => 'rich_content',
            // The legacy rich-content adapter has no container contract. Apps
            // must opt in explicitly through the structured-section SDK.
            'container_compatible' => false,
        ]);
        return $type;
    }

    /** Register a validated v1 structured section descriptor for an active App. */
    public static function registerAppSection(string $app, string $appPath, array $descriptor, string $apiVersion): string
    {
        if (!preg_match('/\A1\.\d+(?:\.\d+)?\z/', $apiVersion)) {
            throw new \InvalidArgumentException('La sección requiere una API compatible 1.x.');
        }
        $registered = \App\Core\Apps\AppSectionDefinition::validate($app, $appPath, $descriptor);
        if ($registered['proposal_fields'] && version_compare($apiVersion, '1.1', '<')) {
            throw new \InvalidArgumentException('Los campos propuestos por Apps requieren section_api 1.1 o superior.');
        }
        $type = $registered['type'];
        if (isset(self::definitions()[$type])) {
            if ((self::$appSectionSchemas[$type] ?? null) === $registered) return $type;
            throw new \InvalidArgumentException('El identificador de sección ya está ocupado.');
        }
        $namespace = 'app_' . str_replace('-', '_', $app);
        $base = self::definitions()['rich_content'];
        self::$appDefinitions[$type] = array_replace($base, [
            'value' => $type,
            'icon' => $registered['icon'],
            'label' => $registered['label']['es'],
            'labels' => $registered['label'],
            'desc' => $registered['description']['es'],
            'descriptions' => $registered['description'],
            'category' => $registered['category'],
            'app' => $app,
            'container_compatible' => $registered['container_compatible'],
            'schema_version' => $registered['schema_version'],
            'contract' => [
                'schema_version' => $registered['schema_version'],
                'proposal_text_fields' => $registered['proposal_fields'],
                'proposal_settings_fields' => [],
            ],
            'fields' => $registered['fields'],
            'editor_resources' => $registered['resources']['editor_script'],
            'editor_template' => '@' . $namespace . '/' . $registered['editor_view'],
            'public_template' => '@' . $namespace . '/' . $registered['public_view'],
            'resources' => $registered['resources'],
            'adapter' => null,
        ]);
        self::$appSectionSchemas[$type] = $registered;
        return $type;
    }

    public static function unregisterAppSections(?string $app = null): void
    {
        if ($app === null) {
            self::$appDefinitions = [];
            self::$appSectionSchemas = [];
            self::$appRegistrationDiagnostics = [];
            return;
        }
        self::$appDefinitions = array_filter(self::$appDefinitions, static fn (array $definition): bool => $definition['app'] !== $app);
        self::$appSectionSchemas = array_filter(self::$appSectionSchemas, static fn (array $definition): bool => !str_starts_with($definition['type'], 'app_' . $app . '_'));
        self::$appRegistrationDiagnostics = array_filter(self::$appRegistrationDiagnostics, static fn (array $row): bool => $row['app'] !== $app);
    }

    public static function recordAppSectionDiagnostic(string $app, string $name, string $reason): void
    {
        self::$appRegistrationDiagnostics[] = ['app' => $app, 'name' => $name, 'reason' => $reason];
    }

    public static function appSectionDiagnostics(): array
    {
        return self::$appRegistrationDiagnostics;
    }

    public static function appSchemaVersion(string $type): ?int
    {
        return self::$appSectionSchemas[self::canonicalType($type)]['schema_version'] ?? null;
    }

    public static function appDefaultContent(string $type): array
    {
        $schema = self::$appSectionSchemas[self::canonicalType($type)] ?? null;
        if (!$schema) return [];
        $defaults = [];
        foreach ($schema['fields'] as $name => $field) {
            if (array_key_exists('default', $field)) $defaults[$name] = $field['default'];
            elseif ($field['type'] === 'repeater') $defaults[$name] = [];
        }
        return $defaults;
    }

    public static function renderType(string $type): string
    {
        $type = self::canonicalType($type);
        return self::$appDefinitions[$type]['adapter'] ?? $type;
    }

    /** Header and footer are layout elements, never public section includes. */
    public static function publicTemplates(): array
    {
        return ['layout_row' => 'sections/layout_row.twig'] + array_column(self::definitions(), 'public_template', 'value');
    }

    public static function editorTemplates(): array
    {
        return array_column(self::definitions(), 'editor_template', 'value') + self::LAYOUT_FORMS;
    }

    public static function pageResources(array $sections): array
    {
        $resources = ['style' => [], 'script' => [], 'markup' => []];
        $collect = static function (array $items) use (&$collect, &$resources): void {
        foreach ($items as $section) {
            $type = $section['type'] ?? '';
            if ($type === 'layout_row') {
                $resources['style']['css/page-composition.css'] = 'css/page-composition.css';
                foreach ((array) ($section['columns'] ?? []) as $children) $collect((array) $children);
                continue;
            }
            if ($type === 'image_gallery' && empty($section['images'])) {
                continue;
            }
            $sectionResources = self::definitions()[$type]['resources'] ?? self::SECTION_RESOURCES[$type] ?? [];
            foreach ($sectionResources as $group => $paths) {
                foreach ((array) $paths as $path) $resources[$group][$path] = $path;
            }
        }
        };
        $collect($sections);
        return $resources;
    }

    /** Validate explicitly allowed proposal fields. Draft authorization and persistence remain in the editor. */
    public static function validateProposal(array $proposal): array
    {
        $type = $proposal['type'] ?? null;
        $canonical = is_string($type) ? self::canonicalType($type) : '';
        $contract = is_string($type) ? (self::definition($type)['contract'] ?? null) : null;
        if ($contract === null || ($proposal['schema_version'] ?? null) !== $contract['schema_version']) {
            return [[], [], ['schema_version' => 'Tipo o versión de sección no admitidos para una propuesta.']];
        }
        $appSchema = self::$appSectionSchemas[$canonical] ?? null;
        $allowedTextFields = $appSchema['proposal_fields'] ?? $contract['proposal_text_fields'];
        $allowedMediaFields = $appSchema === null ? ($contract['proposal_media_fields'] ?? []) : [];
        $content = $proposal['content'] ?? [];
        $settings = $proposal['settings'] ?? [];
        if (!is_array($content) || !is_array($settings)) {
            return [[], [], ['proposal' => 'El contenido y los ajustes deben ser objetos.']];
        }
        $errors = [];
        if (array_diff(array_keys($proposal), ['type', 'schema_version', 'content', 'settings'])) {
            $errors['proposal'] = 'La propuesta contiene propiedades no admitidas.';
        }
        foreach ($content as $field => $value) {
            if (in_array($field, $allowedMediaFields, true)) {
                if ($value === '' || $value === null) {
                    $content[$field] = null;
                    continue;
                }
                $mediaId = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($mediaId === false) {
                    $errors['content.' . $field] = 'Selecciona una imagen de la biblioteca autorizada.';
                    continue;
                }
                $content[$field] = (int) $mediaId;
                continue;
            }
            $limit = $appSchema['fields'][$field]['max_length'] ?? 5000;
            if (!in_array($field, $allowedTextFields, true) || !is_string($value)
                || mb_strlen($value) > $limit || strip_tags($value) !== $value) {
                $errors['content.' . $field] = 'Introduce texto plano en una propiedad admitida.';
            }
        }
        $allowedSettings = $contract['proposal_settings_fields'] ?? [];
        foreach (array_diff(array_keys($settings), $allowedSettings) as $field) {
            $errors['settings.' . $field] = 'Este ajuste no está disponible para propuestas.';
        }
        if ($errors) return [[], [], $errors];
        if ($appSchema !== null) {
            $normalized = [];
            foreach ($content as $field => $value) {
                $normalized[$field] = trim(strip_tags($value));
            }
            return [$normalized, [], []];
        }
        return self::validate($type, $content, $settings);
    }

    public static function icon(string $type): string
    {
        return self::definitions()[$type]['icon'] ?? (isset(self::LAYOUT_FORMS[$type]) ? 'layout' : 'box');
    }

    /** Adapt legacy fields for display/editing without rewriting stored rows. */
    public static function displayContent(string $type, object $content): object
    {
        $view = clone $content;
        $canonical = self::canonicalType($type);
        if ($canonical === 'rich_content' && $type === 'rich_text') {
            $view->html ??= $view->body ?? $view->text ?? $view->content ?? '';
        }
        if ($canonical === 'image_gallery' && $type === 'gallery') {
            $view->images ??= $view->items ?? [];
        }
        if ($canonical === 'accordion' && $type === 'faq') {
            $view->items ??= $view->questions ?? [];
        }
        if ($canonical === 'cards_grid' && $type !== $canonical) {
            $view->cards ??= $view->items ?? $view->features ?? $view->testimonials ?? [];
        }

        foreach (self::CONTRACTS[$canonical]['content_aliases'] ?? [] as $field => $aliases) {
            foreach ($aliases as $alias) {
                $view->$field ??= $view->$alias ?? null;
            }
        }
        foreach (['images', 'cards', 'items', 'logos', 'products', 'overlays'] as $key) {
            if (!isset($view->$key) || !(is_array($view->$key) || is_object($view->$key))) continue;
            $view->$key = array_map(static function ($row) use ($type) {
                $item = is_string($row) ? (object) ['title' => $row] : (object) (array) $row;
                $item->media_id ??= $item->image_id ?? null;
                if ($type === 'gallery') $item->caption ??= $item->alt ?? $item->title ?? '';
                if ($type === 'faq') {
                    $item->question ??= $item->title ?? '';
                    $item->answer ??= $item->text ?? '';
                }
                if ($type === 'testimonials' || $type === 'features_grid') {
                    $item->title ??= $item->name ?? '';
                    $item->text ??= $item->quote ?? $item->description ?? '';
                }
                return $item;
            }, (array) $view->$key);
        }
        return $view;
    }

    /** @return array{0: array, 1: array, 2: array} [content, settings, errors] */
    public static function validateEdit(
        string $type,
        array $content,
        array $settings,
        array $storedContent,
        array $storedSettings,
        array $colorLibrary = [],
    ): array {
        if ($type === PageCompositionContract::ROW_TYPE) {
            try {
                return [$storedContent, PageCompositionContract::normalizeSettings($settings), []];
            } catch (\DomainException $error) {
                return [$storedContent, $storedSettings, ['composition' => $error->getMessage()]];
            }
        }
        $canonical = self::canonicalType($type);
        if (isset(self::$appSectionSchemas[$canonical])) {
            $schemaVersion = self::$appSectionSchemas[$canonical]['schema_version'];
            $storedVersion = (int) ($storedSettings['_app_schema_version'] ?? $schemaVersion);
            if ($storedVersion !== $schemaVersion) {
                return [$storedContent, $storedSettings, ['schema_version' => 'La versión guardada no coincide; el contenido queda protegido contra escritura.']];
            }
            [$normalized, $errors] = \App\Core\Apps\AppSectionDefinition::normalize(
                self::$appSectionSchemas[$canonical], $content, $storedContent
            );
            $settings['_app_schema_version'] = $schemaVersion;
            return [$normalized, self::normalizeCommonSettings($settings), $errors];
        }
        $referenceErrors = [];
        $repeaters = [
            'cards' => ['title'],
            'menu_links' => ['label'],
            'items' => $canonical === 'accordion' ? ['question', 'answer'] : ['title'],
            'logos' => ['media_id'],
            'images' => ['media_id'],
            'overlays' => ['media_id'],
            'products' => ['title', 'media_id'],
            'plans' => ['name'],
        ];
        if ($canonical === 'cards_grid' && ($settings['presentation'] ?? '') === 'testimonials') {
            $repeaters['cards'] = ['name', 'title'];
        }
        foreach ($repeaters as $key => $fields) {
            if (!is_array($content[$key] ?? null)) {
                continue;
            }
            $content[$key] = array_values(array_filter($content[$key], static function ($item) use ($fields) {
                foreach ($fields as $field) {
                    if (!empty($item[$field])) {
                        return true;
                    }
                }
                return false;
            }));
        }
        foreach (['bullets_left', 'bullets_right'] as $field) {
            $raw = $field . '_raw';
            if (isset($content[$raw])) {
                $content[$field] = array_filter(array_map('trim', explode("\n", str_replace("\r", '', $content[$raw]))));
                unset($content[$raw]);
            }
        }

        if (in_array($canonical, ['hero', 'two_column'], true)) {
            // Preserve old keys. When a current media field changes, synchronize
            // any historical key already stored for template import/export.
            $previous = self::displayContent($type, (object) $storedContent);
            foreach (self::CONTRACTS[$canonical]['content_aliases'] as $field => $aliases) {
                if (!array_key_exists($field, $content)) {
                    continue;
                }
                $value = $content[$field];
                $oldValue = $previous->$field ?? null;
                if (!is_scalar($value) && $value !== null) {
                    $referenceErrors[$field] = 'Selecciona un recurso multimedia válido.';
                    continue;
                }
                if ((is_scalar($oldValue) || $oldValue === null) && (string) $value === (string) $oldValue) {
                    continue;
                }
                foreach ($aliases as $alias) {
                    if (array_key_exists($alias, $storedContent)) {
                        $storedContent[$alias] = $content[$field];
                    }
                }
            }
            $content = array_replace($storedContent, $content);
        }

        if ($canonical === 'two_column') {
            // An unchecked checkbox is absent from the submission.
            unset($storedSettings['hide'], $storedSettings['reverse_mobile'],
                $storedSettings['cover_height'], $storedSettings['text_overlay']);
            if (is_array($settings['animation'] ?? null)) {
                $previousAnimation = (array) ($storedSettings['animation'] ?? []);
                unset($previousAnimation['once']);
                $settings['animation'] = array_replace($previousAnimation, $settings['animation']);
            }
            foreach (array_keys(self::TWO_COLUMN_TEXT_COLOR_ERRORS) as $field) {
                // Imported or historical invalid colors should not block an unrelated edit.
                if (self::textColor($storedSettings[$field] ?? null) === '') {
                    unset($storedSettings[$field]);
                }
            }
            $referenceErrors = self::mergeColorReferences($settings, $storedSettings, $colorLibrary);
            $background = $settings['background_color'] ?? '';
            if ($background !== '' && $background !== ($storedSettings['background_color'] ?? null)
                && (!is_string($background) || !preg_match('/\A#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})\z/i', $background))) {
                $referenceErrors['background_color'] ??= 'Introduce un color hexadecimal para el fondo, por ejemplo #EDF5FC.';
            }
            $settings = array_replace($storedSettings, $settings);
        }

        if ($canonical === 'product_catalog') {
            $referenceErrors = self::mergeColorReferences($settings, $storedSettings, $colorLibrary);
            unset($storedSettings['show_prices'], $storedSettings['show_summary'], $storedSettings['show_all']);
            $settings = array_replace($storedSettings, $settings);
        }
        [$content, $settings, $errors] = self::validate($type, $content, $settings);
        return [$content, $settings, $referenceErrors + $errors];
    }

    /** Filter saved references for presentation. Their fallback is the corresponding hex field. */
    public static function colorRefs(mixed $value): array
    {
        $references = array_intersect_key((array) $value, array_flip(BrandColorLibrary::SECTION_FIELDS));
        return array_filter($references, BrandColorLibrary::validId(...));
    }

    private static function mergeColorReferences(array &$settings, array &$stored, array $library): array
    {
        $references = self::colorRefs($stored['color_refs'] ?? null);
        $provided = $settings['color_refs'] ?? [];
        unset($settings['color_refs'], $stored['color_refs']);
        if (!is_array($provided)) {
            return ['background_color' => 'Revisa el color de la biblioteca seleccionado.'];
        }

        $errors = [];
        foreach (BrandColorLibrary::SECTION_FIELDS as $field) {
            $savedId = $references[$field] ?? null;
            if (!array_key_exists($field, $provided)) {
                if ($savedId !== null) {
                    unset($settings[$field]);
                }
                continue;
            }

            $id = $provided[$field];
            if ($id === '') {
                unset($references[$field]);
                continue;
            }
            if (!BrandColorLibrary::validId($id)) {
                $errors[$field] = 'Elige un color disponible en la biblioteca.';
                continue;
            }
            $color = BrandColorLibrary::color($library, $id);
            if ($id !== $savedId && (!$color || $color['archived'])) {
                $errors[$field] = 'Elige un color disponible en la biblioteca.';
                continue;
            }
            if ($color) {
                // A client cannot replace the fallback for a linked color.
                $references[$field] = $id;
                $settings[$field] = $color['hex'];
            } else {
                // A partial template import may lack the original library.
                unset($settings[$field]);
            }
        }
        if ($references) {
            $settings['color_refs'] = $references;
        }
        return $errors;
    }

    /**
     * @param  array $content  decoded content payload ($_POST['content'])
     * @param  array $settings decoded settings payload ($_POST['settings'])
     * @return array{0:array,1:array,2:array} [content, settings, errors]
     */
    public static function validate(string $type, array $content, array $settings): array
    {
        if ($type === PageCompositionContract::ROW_TYPE) {
            try {
                return [$content, PageCompositionContract::normalizeSettings($settings), []];
            } catch (\DomainException $error) {
                return [$content, $settings, ['composition' => $error->getMessage()]];
            }
        }
        $canonical = self::canonicalType($type);
        if (isset(self::$appSectionSchemas[$canonical])) {
            $schemaVersion = self::$appSectionSchemas[$canonical]['schema_version'];
            $storedVersion = (int) ($settings['_app_schema_version'] ?? $schemaVersion);
            if ($storedVersion !== $schemaVersion) {
                return [$content, $settings, ['schema_version' => 'La versión guardada de esta sección no es compatible.']];
            }
            [$normalized, $errors] = \App\Core\Apps\AppSectionDefinition::normalize(self::$appSectionSchemas[$canonical], $content, $content);
            return [$normalized, self::normalizeCommonSettings($settings), $errors];
        }
        $type = self::renderType($type);
        $errors = [];
        if ($type === 'product_catalog') {
            [$content,$settings,$errors] = \App\Services\CatalogSection::validate($content,$settings);
        }

        $contract = self::CONTRACTS[$type] ?? [];
        foreach ($contract['pixel_ranges'] ?? [] as $field => [$min, $max]) {
            if (!array_key_exists($field, $settings)) continue;
            if (!is_scalar($settings[$field])) {
                $errors[$field] = 'Introduce una medida en píxeles, por ejemplo 900 o 900px.';
                continue;
            }
            $raw = trim((string) $settings[$field]);
            if ($raw === '') { unset($settings[$field]); continue; }
            if (!preg_match('/^-?\\d+(?:\\.\\d+)?\\s*(?:px)?$/i', $raw)) {
                $errors[$field] = 'Introduce una medida en píxeles, por ejemplo 900 o 900px.';
                continue;
            }
            $value = (float) preg_replace('/\\s*px$/i', '', $raw);
            if ($value < $min || $value > $max) {
                $errors[$field] = "Usa un valor entre {$min} y {$max} px.";
                continue;
            }
            $settings[$field] = (int) round($value);
        }

        $settings = self::normalizeCommonSettings($settings);
        $settings = self::normalizeTypeSettings($type, $settings);
        $content = self::sanitizeMarkedRichText($content);

        if ($type === 'cards_grid') {
            $mode = $settings['presentation'] ?? '';
            $settings['presentation'] = in_array($mode, ['cards', 'testimonials'], true) ? $mode : 'cards';
            if ($settings['presentation'] === 'testimonials') {
                foreach (($content['cards'] ?? []) as $i => $card) {
                    if (!is_array($card)) continue;
                    $content['cards'][$i]['quote'] = trim((string) ($card['quote'] ?? $card['text'] ?? ''));
                    $content['cards'][$i]['name'] = trim((string) ($card['name'] ?? $card['title'] ?? ''));
                    $content['cards'][$i]['role'] = trim((string) ($card['role'] ?? ''));
                    $content['cards'][$i]['company'] = trim((string) ($card['company'] ?? ''));
                    $content['cards'][$i]['photo_alt'] = trim((string) ($card['photo_alt'] ?? ''));
                    $content['cards'][$i]['rating'] = self::clampInt($card['rating'] ?? 0, 0, 5);
                    $content['cards'][$i]['attribution_url'] = self::safeSectionUrl($card['attribution_url'] ?? '');
                }
            }
        }
        if ($type === 'pricing_table') {
            $plans = array_slice(is_array($content['plans'] ?? null) ? $content['plans'] : [], 0, 6);
            foreach ($plans as $i => $plan) {
                if (!is_array($plan)) { unset($plans[$i]); continue; }
                $plans[$i]['name'] = trim(strip_tags((string) ($plan['name'] ?? '')));
                $plans[$i]['price'] = self::safePrice($plan['price'] ?? '');
                $plans[$i]['currency'] = self::safeCurrency($plan['currency'] ?? '');
                $plans[$i]['billing_period'] = trim(strip_tags((string) ($plan['billing_period'] ?? '')));
                $plans[$i]['description'] = trim(strip_tags((string) ($plan['description'] ?? '')));
                $plans[$i]['features'] = implode("\n", array_slice(array_values(array_filter(array_map(
                    static fn ($v) => trim(strip_tags((string) $v)),
                    preg_split('/\\r\\n|\\r|\\n/', (string) ($plan['features'] ?? '')) ?: []
                ))), 0, 20));
                $plans[$i]['cta_text'] = trim(strip_tags((string) ($plan['cta_text'] ?? '')));
                $plans[$i]['cta_url'] = self::safeSectionUrl($plan['cta_url'] ?? '');
                $plans[$i]['quote_only'] = !empty($plan['quote_only']) ? 1 : 0;
                $plans[$i]['featured'] = !empty($plan['featured']) ? 1 : 0;
                $plans[$i]['note'] = trim(strip_tags((string) ($plan['note'] ?? '')));
            }
            $content['plans'] = array_values($plans);
        }

        if ($type === 'two_column') {
            foreach (self::TWO_COLUMN_TEXT_COLOR_ERRORS as $field => $message) {
                if (!array_key_exists($field, $settings)) {
                    continue;
                }
                $value = $settings[$field];
                if (self::textColor($value) === '') {
                    unset($settings[$field]);
                    if ($value !== '') {
                        $errors[$field] = $message;
                    }
                }
            }
            if (array_key_exists('show_title', $settings)) {
                $settings['show_title'] = self::showsTitle($settings['show_title']);
            }
        }

        // Required content per type.
        foreach ($contract['required'] ?? [] as $field => $message) {
            if (!is_string($content[$field] ?? null) || trim($content[$field]) === '') {
                $errors[$field] = $message;
            }
        }
        if ($type === 'rich_content' && is_string($content['html'] ?? null)) {
            $content['html'] = HtmlSanitizer::clean($content['html']);
        }

        return [$content, $settings, $errors];
    }

    /** Sanitize only fields the editor explicitly saved as HTML. */
    private static function sanitizeMarkedRichText(array $content): array
    {
        foreach ($content as $key => $value) {
            if (is_array($value)) {
                $content[$key] = self::sanitizeMarkedRichText($value);
            }
        }
        foreach ($content as $key => $format) {
            if (!is_string($key) || !str_ends_with($key, '_format')) continue;
            if ($format !== 'html') {
                unset($content[$key]);
                continue;
            }
            $field = substr($key, 0, -7);
            if (is_string($content[$field] ?? null)) {
                $content[$field] = HtmlSanitizer::clean($content[$field]);
            }
        }
        return $content;
    }

    /** Settings shared by every section type. */
    private static function normalizeCommonSettings(array $s): array
    {
        // Enumerated layout knobs — mirror SectionPresenter's whitelists.
        $s = self::enum($s, 'alignment',      ['left', 'center', 'right']);
        $s = self::enum($s, 'block_alignment', ['left', 'center', 'right']);
        $s = self::enum($s, 'valign',         ['top', 'center', 'bottom']);
        $s = self::enum($s, 'padding_top',    ['none', 'small', 'medium', 'large']);
        $s = self::enum($s, 'padding_bottom', ['none', 'small', 'medium', 'large']);
        $s = self::enum($s, 'button_style',   ['solid', 'outline', 'arrow']);
        $s = self::enum($s, 'title_level',    ['h1', 'h2', 'h3']);
        $s = self::enum($s, 'title_size',     ['compact', 'normal', 'large', 'featured']);
        $s = self::enum($s, 'body_size',      ['compact', 'normal', 'large']);

        // Background color: keep only a valid #hex, otherwise drop the key so
        // the presenter falls back cleanly.
        if (array_key_exists('background_color', $s) && self::storedBackgroundColor($s['background_color']) === '') {
            unset($s['background_color']);
        }

        // Preserve legacy unit-based height. It is shown in the advanced UI
        // and continues to render until a new pixel height is saved.
        if (array_key_exists('min_height', $s)) {
            if (!preg_match('/^[0-9]+(\.[0-9]+)?(vh|vw|px|%|em|rem)$/', trim((string) $s['min_height']))) {
                unset($s['min_height']);
            }
        }

        // Responsive overrides (Fase 5).
        if (isset($s['hide']) && is_array($s['hide'])) {
            $hide = [];
            foreach (['desktop', 'tablet', 'mobile'] as $dev) {
                if (!empty($s['hide'][$dev])) $hide[$dev] = 1;
            }
            if ($hide) { $s['hide'] = $hide; } else { unset($s['hide']); }
        }
        if (array_key_exists('reverse_mobile', $s)) {
            if (!empty($s['reverse_mobile'])) { $s['reverse_mobile'] = 1; } else { unset($s['reverse_mobile']); }
        }
        if (isset($s['spacing']) && is_array($s['spacing'])) {
            $spacing = [];
            foreach (['pt', 'pb', 'mt', 'mb'] as $edge) {
                $v = (string) ($s['spacing'][$edge] ?? '');
                if (in_array($v, ['sm', 'md', 'lg', 'xl'], true)) $spacing[$edge] = $v;
            }
            if ($spacing) { $s['spacing'] = $spacing; } else { unset($s['spacing']); }
        }

        // Animation timing, when present.
        if (isset($s['animation']) && is_array($s['animation'])) {
            if (isset($s['animation']['duration_ms'])) {
                $s['animation']['duration_ms'] = self::clampInt($s['animation']['duration_ms'], 0, 60000);
            }
            if (isset($s['animation']['delay_ms'])) {
                $s['animation']['delay_ms'] = self::clampInt($s['animation']['delay_ms'], 0, 60000);
            }
        }

        return $s;
    }

    /** Settings specific to a given section type. */
    private static function normalizeTypeSettings(string $type, array $s): array
    {
        switch ($type) {
            case 'hero':
                if (isset($s['blur_px']))         $s['blur_px']         = self::clampInt($s['blur_px'], 0, self::HERO_BLUR_MAX);
                if (isset($s['overlay_opacity'])) $s['overlay_opacity'] = self::clampFloat($s['overlay_opacity'], 0.0, 1.0);
                // New vertical offsets are absolute CSS pixels. Keep the old
                // vh setting available for pages that have not migrated it.
                if (isset($s['valign_offset'])) $s['valign_offset'] = self::clampInt($s['valign_offset'], -40, 40);
                $s = self::enum($s, 'background_type', ['image', 'youtube', 'vimeo', 'video']);
                break;

            case 'news_grid':
                if (isset($s['limit'])) {
                    $s['limit'] = self::clampInt($s['limit'], 1, 6);
                }
                $s = self::enum($s, 'source', ['blog']);
                break;

            case 'logo_carousel':
                if (isset($s['speed'])) $s['speed'] = self::clampInt($s['speed'], 5, 120);
                break;

            case 'image_gallery':
                if (isset($s['columns'])) {
                    $cols = (int) $s['columns'];
                    $s['columns'] = in_array($cols, [2, 3, 4], true) ? $cols : 3;
                }
                $s = self::enum($s, 'gap', ['none', 'small', 'medium', 'large']);
                break;

            case 'product_gallery':
                // Container layout only — per-product fields are sanitized at
                // render time by SectionPresenter and pruned in PagesController.
                if (isset($s['columns'])) {
                    $cols = (int) $s['columns'];
                    $s['columns'] = in_array($cols, [2, 3, 4], true) ? $cols : 3;
                }
                $s = self::enum($s, 'gap', ['none', 'small', 'medium', 'large']);
                break;

            case 'pricing_table':
                if (isset($s['columns'])) {
                    $cols = (int) $s['columns'];
                    $s['columns'] = in_array($cols, [1, 2, 3, 4], true) ? $cols : 3;
                }
                $s = self::enum($s, 'gap', ['small', 'medium', 'large']);
                break;

            case 'hero_animated':
            case 'cinematic_hero':
                // Background overlay.
                if (isset($s['blur_px']))         $s['blur_px']         = self::clampInt($s['blur_px'], 0, self::CINEMATIC_HERO_BLUR_MAX);
                if (isset($s['overlay_opacity'])) $s['overlay_opacity'] = self::clampFloat($s['overlay_opacity'], 0.0, 1.0);

                // Typography enums (sizes). Colors are validated at render time
                // by SectionPresenter::sanitizeHex, so we leave them as-is here.
                $s = self::enum($s, 'h1_size',   ['small', 'medium', 'large', 'xlarge']);
                $s = self::enum($s, 'text_size', ['small', 'medium', 'large']);
                $s = self::enum($s, 'title_level', ['h1', 'h2', 'h3']);

                // Content placement: 3×3 anchor + text alignment.
                $s = self::enum($s, 'content_anchor', [
                    'top-left', 'top-center', 'top-right',
                    'center-left', 'center-center', 'center-right',
                    'bottom-left', 'bottom-center', 'bottom-right',
                ]);
                $s = self::enum($s, 'text_align', ['left', 'center', 'right']);

                // Animation. duration/delay/stagger are all clamped to a sane
                // ms range — they end up as inline CSS custom properties, so an
                // out-of-range value can't break layout or be abused.
                $s = self::enum($s, 'animation_style',
                    ['fade', 'slideUp', 'slideDown', 'slideLeft', 'slideRight', 'zoom', 'scaleUp']);
                if (isset($s['anim_duration'])) $s['anim_duration'] = self::clampInt($s['anim_duration'], 0, 60000);
                if (isset($s['anim_delay']))    $s['anim_delay']    = self::clampInt($s['anim_delay'], 0, 60000);
                if (isset($s['anim_stagger']))  $s['anim_stagger']  = self::clampInt($s['anim_stagger'], 0, 5000);

                // CTA knobs.
                $s = self::enum($s, 'cta_style', ['solid', 'outline']);
                $s = self::enum($s, 'cta_size',  ['small', 'medium', 'large']);
                if (isset($s['cta_radius'])) $s['cta_radius'] = self::clampInt($s['cta_radius'], 0, 50);
                break;

            case 'accordion':
                $s = self::enum($s, 'image_position', ['left', 'right', 'none']);
                if (isset($s['image_width'])) $s['image_width'] = self::clampInt($s['image_width'], 20, 80);
                // Colors (accordion_bg, accordion_color, accordion_border_color,
                // title_color) are validated at render time by
                // SectionPresenter::sanitizeHex/sanitizeAccent, so we leave them
                // as-is here — same convention as cinematic_hero above.
                if (array_key_exists('strict', $s)) {
                    if (!empty($s['strict'])) { $s['strict'] = 1; } else { unset($s['strict']); }
                }
                break;
        }

        return $s;
    }

    // ─── Primitives ──────────────────────────────────────────────────────

    public static function storedBackgroundColor(mixed $value): string
    {
        return is_string($value) && preg_match('/\A#[0-9a-fA-F]{3,8}\z/', $value) ? $value : '';
    }

    public static function textColor(mixed $value): string
    {
        return is_string($value) && preg_match('/\A#[0-9a-fA-F]{6}\z/', $value) ? $value : '';
    }

    public static function showsTitle(mixed $value): bool
    {
        return !in_array($value, [false, 0, '0'], true);
    }

    /** Whitelist a present key; drop it if the value isn't allowed. */
    private static function enum(array $s, string $key, array $allowed): array
    {
        if (array_key_exists($key, $s) && !in_array($s[$key], $allowed, true)) {
            unset($s[$key]);
        }
        return $s;
    }

    private static function safeSectionUrl(mixed $url): string
    {
        if (!is_string($url)) return '';
        $url = trim($url);
        if ($url === '' || str_starts_with($url, '/') || str_starts_with($url, '#')) return $url;
        return preg_match('/\\Ahttps?:\\/\\//i', $url) && filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
    }

    private static function safePrice(mixed $price): string
    {
        if (!is_scalar($price)) return '';
        $price = trim((string) $price);
        return preg_match('/\\A(?:0|[1-9][0-9]{0,8})(?:[.,][0-9]{1,2})?\\z/', $price) ? $price : '';
    }

    private static function safeCurrency(mixed $currency): string
    {
        if (!is_string($currency)) return '';
        $currency = strtoupper(trim($currency));
        return preg_match('/\\A[A-Z]{3}\\z/', $currency) ? $currency : '';
    }

    private static function clampInt(mixed $v, int $min, int $max): int
    {
        return max($min, min($max, (int) $v));
    }

    private static function clampFloat(mixed $v, float $min, float $max): float
    {
        return max($min, min($max, (float) $v));
    }
}
