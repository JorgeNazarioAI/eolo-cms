<?php
declare(strict_types=1);

namespace App\Services;

use JsonException;

final class SeoSchemaValidator
{
    /** @return list<string> */
    public static function validate(string $json, bool $blogPost = false): array
    {
        $json = trim($json);
        if ($json === '') {
            return [];
        }
        if (strlen($json) > 20000) {
            return [self::translate('seo_schema_too_large', 'El JSON-LD supera el tamaño máximo de 20 KB.')];
        }

        try {
            $schema = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            return [self::translate('seo_schema_invalid_json', 'El JSON-LD no tiene un formato JSON válido.')];
        }

        if (!is_object($schema) && !is_array($schema)) {
            return [self::translate('seo_schema_invalid_root', 'El JSON-LD debe ser un objeto o una lista de objetos.')];
        }

        if (!$blogPost) {
            return [];
        }

        $types = [];
        self::collectTypes($schema, $types);
        $duplicates = array_intersect($types, ['Article', 'BlogPosting', 'NewsArticle', 'BreadcrumbList']);
        if ($duplicates !== []) {
            return [self::translate(
                'seo_schema_duplicate_builtin',
                'El blog ya genera los datos estructurados del artículo y sus breadcrumbs. Quita los tipos duplicados.'
            ) . ' ' . implode(', ', array_unique($duplicates))];
        }

        return [];
    }

    private static function collectTypes(mixed $value, array &$types): void
    {
        if (is_object($value)) {
            if (isset($value->{'@type'})) {
                foreach ((array) $value->{'@type'} as $type) {
                    if (is_string($type)) {
                        $types[] = $type;
                    }
                }
            }
            foreach (get_object_vars($value) as $child) {
                self::collectTypes($child, $types);
            }
        } elseif (is_array($value)) {
            foreach ($value as $child) {
                self::collectTypes($child, $types);
            }
        }
    }

    private static function translate(string $key, string $fallback): string
    {
        if (function_exists('__')) {
            $translated = __('blog_' . $key);
            if ($translated !== 'blog_' . $key) {
                return $translated;
            }
        }
        return $fallback;
    }
}
