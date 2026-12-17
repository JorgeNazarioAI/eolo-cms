<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use App\Core\PageCompositionContract;
use App\Core\SectionSchema;
use App\Core\SlugValidator;
use DomainException;

/** Server-side contract for saved briefs and reviewed site plans. */
final class GuidedSiteContract
{
    public const SCHEMA_VERSION = 1;
    public const MAX_PAGES = 10;
    public const MAX_SECTIONS_PER_PAGE = 24;

    public static function brief(array $input): array
    {
        $text = static function (mixed $value, int $limit): string {
            if (!is_string($value) && !is_numeric($value)) return '';
            return mb_substr(trim(strip_tags((string) $value)), 0, $limit);
        };

        $brief = [
            'business_name' => $text($input['business_name'] ?? '', 160),
            'sector' => $text($input['sector'] ?? '', 32),
            'audience' => $text($input['audience'] ?? '', 500),
            'objective' => $text($input['objective'] ?? '', 1000),
            'language' => $text($input['language'] ?? 'es', 2),
            'services' => self::serviceList($input['services'] ?? ''),
            'location' => $text($input['location'] ?? '', 200),
            'contact_email' => $text($input['contact_email'] ?? '', 180),
            'contact_phone' => $text($input['contact_phone'] ?? '', 40),
            'contact_website' => $text($input['contact_website'] ?? '', 255),
        ];

        if ($brief['business_name'] === '') throw new DomainException('Indica el nombre del negocio.');
        if (!in_array($brief['sector'], ['services', 'commerce', 'industrial'], true)) throw new DomainException('Selecciona uno de los sectores disponibles.');
        if ($brief['objective'] === '') throw new DomainException('Describe el objetivo principal del sitio.');
        if (!in_array($brief['language'], ['es', 'en', 'pt'], true)) throw new DomainException('Selecciona español, inglés o portugués.');
        if ($brief['contact_email'] !== '' && !filter_var($brief['contact_email'], FILTER_VALIDATE_EMAIL)) throw new DomainException('Revisa el correo de contacto.');
        if ($brief['contact_phone'] !== '' && !preg_match('/\A[+()0-9 .-]{6,40}\z/D', $brief['contact_phone'])) throw new DomainException('Revisa el teléfono de contacto.');
        if ($brief['contact_website'] !== '') {
            $parts = parse_url($brief['contact_website']);
            if (!filter_var($brief['contact_website'], FILTER_VALIDATE_URL)
                || !is_array($parts)
                || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
                throw new DomainException('Usa una URL pública que empiece por http:// o https://.');
            }
        }
        return $brief;
    }

    /** @return list<string> */
    private static function serviceList(mixed $value): array
    {
        if (is_array($value)) $items = $value;
        elseif (is_string($value)) $items = preg_split('/\r\n|\r|\n|,/', $value) ?: [];
        else $items = [];
        $out = [];
        foreach ($items as $item) {
            if (!is_string($item)) continue;
            $item = mb_substr(trim(strip_tags($item)), 0, 140);
            if ($item !== '') $out[] = $item;
            if (count($out) >= 12) break;
        }
        return array_values(array_unique($out));
    }

    /** Validate editable map/content while retaining only the declared fields. */
    public static function plan(array $input): array
    {
        $schemaVersion = $input['schema_version'] ?? null;
        if (!in_array($schemaVersion, [self::SCHEMA_VERSION, (string) self::SCHEMA_VERSION], true)
            || !is_array($input['pages'] ?? null)) {
            throw new DomainException('El plan no cumple la versión esperada. Vuelve a generar el mapa.');
        }
        if (isset($input['composition_contract']) && (string) $input['composition_contract'] !== (string) PageCompositionContract::VERSION) {
            throw new DomainException('El contrato del constructor cambió. Vuelve a preparar el mapa antes de aplicarlo.');
        }
        if (count($input['pages']) < 1 || count($input['pages']) > self::MAX_PAGES) {
            throw new DomainException('El mapa debe tener entre una y ' . self::MAX_PAGES . ' páginas.');
        }

        $pages = [];
        $keys = [];
        $slugs = [];
        foreach (array_values($input['pages']) as $pageIndex => $rawPage) {
            if (!is_array($rawPage)) throw new DomainException('Una página del mapa no tiene el formato esperado.');
            $key = self::plain($rawPage['page_key'] ?? '', 40);
            $title = self::plain($rawPage['title'] ?? '', 200);
            $slug = SlugValidator::normalize(self::plain($rawPage['slug'] ?? '', 200));
            if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D', $key) || isset($keys[$key])) throw new DomainException('Cada página necesita una clave estable y única.');
            if ($title === '' || $slug === '' || strlen($slug) > 200) throw new DomainException('Revisa el título y la ruta de cada página.');
            if (isset($slugs[$slug])) throw new DomainException('Dos páginas del mapa comparten la ruta /' . $slug . '.');
            $keys[$key] = true;
            $slugs[$slug] = true;
            $rawSections = $rawPage['sections'] ?? [];
            if (!is_array($rawSections) || count($rawSections) < 1 || count($rawSections) > self::MAX_SECTIONS_PER_PAGE) {
                throw new DomainException('Cada página debe tener entre una y ' . self::MAX_SECTIONS_PER_PAGE . ' secciones.');
            }
            $sections = [];
            $sectionKeys = [];
            foreach (array_values($rawSections) as $sectionIndex => $rawSection) {
                if (!is_array($rawSection)) throw new DomainException('Una sección no tiene el formato esperado.');
                $sectionKey = self::plain($rawSection['section_key'] ?? '', 60);
                $type = self::plain($rawSection['type'] ?? '', 64);
                if (!preg_match('/\A[a-z0-9][a-z0-9_-]{0,59}\z/D', $sectionKey) || isset($sectionKeys[$sectionKey])) throw new DomainException('Cada sección necesita una clave estable y única.');
                if (!SectionSchema::isPersistable($type) || $type === PageCompositionContract::ROW_TYPE) throw new DomainException('Una receta incluye un tipo de sección que no está disponible.');
                $sectionKeys[$sectionKey] = true;
                $content = self::sectionContent($type, $rawSection['content'] ?? []);
                [$normalized, $settings, $errors] = SectionSchema::validateEdit($type, $content, (array) ($rawSection['settings'] ?? []), [], [], []);
                if ($errors) throw new DomainException('Revisa la sección ' . ($sectionIndex + 1) . ': ' . reset($errors));
                // Catalog references are generated inside the batch transaction
                // after draft products exist; never accept or persist client IDs.
                if ($type === 'product_catalog') unset($normalized['product_refs'], $normalized['category_ref']);
                $sections[] = [
                    'section_key' => $sectionKey,
                    'type' => $type,
                    'content' => $normalized,
                    'settings' => $settings,
                    'origins' => self::origins($rawSection['origins'] ?? [], $normalized),
                    'warnings' => self::stringList($rawSection['warnings'] ?? [], 8, 300),
                ];
            }
            $pages[] = [
                'page_key' => $key,
                'title' => $title,
                'slug' => $slug,
                'approved' => !array_key_exists('approved', $rawPage) || in_array($rawPage['approved'], [true, 1, '1', 'on'], true),
                'sections' => $sections,
                'warnings' => self::stringList($rawPage['warnings'] ?? [], 8, 300),
            ];
        }
        return [
            'schema_version' => self::SCHEMA_VERSION,
            'composition_contract' => PageCompositionContract::VERSION,
            'pages' => $pages,
            'identity_variant' => self::plain($input['identity_variant'] ?? '', 32),
        ];
    }

    private static function sectionContent(string $type, mixed $raw): array
    {
        if (!is_array($raw)) throw new DomainException('El contenido de la sección debe ser un objeto.');
        $allowed = match ($type) {
            'hero', 'hero_animated', 'cinematic_hero' => ['h1', 'subtitle', 'cta_text'],
            'cards_grid' => ['title', 'subtitle', 'cards'],
            'contact_form' => ['title', 'subtitle'],
            'product_catalog' => ['title', 'description'],
            'product_gallery' => ['title', 'subtitle', 'products'],
            'two_column' => ['left_title', 'left_text', 'right_text'],
            default => throw new DomainException('Este tipo de sección no está habilitado en el catálogo guiado.'),
        };
        if (array_diff(array_keys($raw), $allowed)) throw new DomainException('El contenido contiene campos no permitidos.');
        $out = [];
        foreach ($raw as $key => $value) {
            if (!is_string($key) || !preg_match('/\A[a-z][a-z0-9_]{0,59}\z/D', $key)) throw new DomainException('El nombre de un campo no es válido.');
            if (in_array($key, ['cards', 'products'], true)) {
                if (!is_array($value) || count($value) > 12) throw new DomainException('La lista de elementos supera el límite permitido.');
                $items = [];
                foreach ($value as $item) {
                    if (!is_array($item) || array_diff(array_keys($item), ['title', 'text', 'description', 'features'])) throw new DomainException('Un elemento de la lista contiene campos no permitidos.');
                    $clean = [];
                    foreach ($item as $itemKey => $itemValue) {
                        if ($itemKey === 'features') {
                            if (!is_array($itemValue) || count($itemValue) > 12) throw new DomainException('Revisa las características del elemento.');
                            $clean['features'] = array_map(static fn ($v) => self::plain($v, 160), $itemValue);
                        } else {
                            $clean[$itemKey] = self::plain($itemValue, $itemKey === 'description' || $itemKey === 'text' ? 1000 : 160);
                        }
                    }
                    if (!empty($clean['title'])) $items[] = $clean;
                }
                $out[$key] = $items;
                continue;
            }
            if (!is_string($value) && !is_numeric($value)) throw new DomainException('Un valor de texto no tiene el formato esperado.');
            $out[$key] = self::plain($value, in_array($key, ['subtitle', 'description', 'left_text', 'right_text'], true) ? 3000 : 500);
        }
        return $out;
    }

    private static function plain(mixed $value, int $limit): string
    {
        if (!is_string($value) && !is_numeric($value)) return '';
        return mb_substr(trim(strip_tags((string) $value)), 0, $limit);
    }

    private static function stringList(mixed $values, int $limit, int $length): array
    {
        if (!is_array($values)) return [];
        $out = [];
        foreach ($values as $value) {
            $value = self::plain($value, $length);
            if ($value !== '') $out[] = $value;
            if (count($out) >= $limit) break;
        }
        return array_values(array_unique($out));
    }

    private static function origins(mixed $raw, array $content): array
    {
        if (!is_array($raw)) return [];
        $allowed = ['brief', 'brief_plus_placeholder', 'recipe', 'placeholder', 'manual'];
        $out = [];
        foreach (array_intersect_key($raw, $content) as $field => $origin) {
            if (is_string($field) && is_string($origin) && in_array($origin, $allowed, true)) $out[$field] = $origin;
        }
        return $out;
    }
}
