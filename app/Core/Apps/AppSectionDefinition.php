<?php
declare(strict_types=1);

namespace App\Core\Apps;

/** Validated, inert descriptor for a section owned by an installed App. */
final class AppSectionDefinition
{
    private const FIELD_TYPES = ['text', 'textarea', 'time', 'boolean', 'repeater'];

    public static function validate(string $slug, string $appPath, array $descriptor): array
    {
        if (array_diff(array_keys($descriptor), ['name', 'schema_version', 'label', 'description', 'category', 'icon', 'fields', 'editor_view', 'public_view', 'resources', 'proposal_fields', 'container_compatible'])) {
            throw new \InvalidArgumentException('El descriptor contiene propiedades no admitidas.');
        }
        $name = (string) ($descriptor['name'] ?? '');
        $version = $descriptor['schema_version'] ?? null;
        if (!preg_match('/\A[a-z][a-z0-9_]{0,39}\z/', $name)
            || !is_int($version) || $version < 1 || $version > 65535) {
            throw new \InvalidArgumentException('Identidad o versión del esquema de sección inválida.');
        }
        $label = self::localizedText($descriptor['label'] ?? null);
        $description = self::localizedText($descriptor['description'] ?? ['es' => $label['es']]);
        $containerCompatible = $descriptor['container_compatible'] ?? false;
        if (!is_bool($containerCompatible)) throw new \InvalidArgumentException('container_compatible debe ser booleano.');
        $category = trim(strip_tags((string) ($descriptor['category'] ?? 'apps')));
        $icon = (string) ($descriptor['icon'] ?? 'puzzle');
        if ($category === '' || mb_strlen($category) > 40 || !preg_match('/\A[a-z0-9-]{1,40}\z/', $icon)) {
            throw new \InvalidArgumentException('Categoría o icono de sección inválido.');
        }
        $fields = self::fieldMap($descriptor['fields'] ?? null);
        $proposalFields = $descriptor['proposal_fields'] ?? [];
        if (!is_array($proposalFields) || count($proposalFields) > 20) {
            throw new \InvalidArgumentException('La lista de campos propuestos no es válida.');
        }
        $proposalFields = array_values(array_unique($proposalFields));
        foreach ($proposalFields as $fieldName) {
            if (!is_string($fieldName) || !isset($fields[$fieldName])
                || !in_array($fields[$fieldName]['type'], ['text', 'textarea'], true)) {
                throw new \InvalidArgumentException('Las propuestas de Apps solo admiten campos text o textarea declarados.');
            }
        }
        $editor = self::viewPath($appPath, $descriptor['editor_view'] ?? null);
        $public = self::viewPath($appPath, $descriptor['public_view'] ?? null);
        $resources = self::resources($appPath, $descriptor['resources'] ?? []);
        return [
            'name' => $name,
            'type' => 'app_' . $slug . '_' . $name,
            'schema_version' => $version,
            'label' => $label,
            'description' => $description,
            'category' => $category,
            'icon' => $icon,
            'fields' => $fields,
            'proposal_fields' => $proposalFields,
            'container_compatible' => $containerCompatible,
            'editor_view' => $editor,
            'public_view' => $public,
            'resources' => $resources,
        ];
    }

    private static function localizedText(mixed $value): array
    {
        if (is_string($value)) $value = ['es' => $value];
        if (!is_array($value)) throw new \InvalidArgumentException('El texto de sección debe ser una cadena o mapa de idioma.');
        $out = [];
        foreach (['es', 'en', 'pt'] as $lang) {
            $text = trim(strip_tags((string) ($value[$lang] ?? $value['es'] ?? '')));
            if ($lang === 'es' && $text === '') throw new \InvalidArgumentException('La sección necesita una etiqueta en español.');
            if (mb_strlen($text) > 160) throw new \InvalidArgumentException('El texto de sección supera el límite.');
            $out[$lang] = $text;
        }
        return $out;
    }

    private static function fieldMap(mixed $fields, int $depth = 0): array
    {
        if (!is_array($fields) || !$fields || count($fields) > 40 || $depth > 1) {
            throw new \InvalidArgumentException('El esquema debe declarar entre 1 y 40 campos.');
        }
        $out = [];
        foreach ($fields as $name => $field) {
            if (!is_string($name) || !preg_match('/\A[a-z][a-z0-9_]{0,39}\z/', $name) || !is_array($field)) {
                throw new \InvalidArgumentException('Nombre o definición de campo inválido.');
            }
            if (array_diff(array_keys($field), ['type', 'label', 'required', 'max_length', 'default', 'max_items', 'fields'])) {
                throw new \InvalidArgumentException('El campo contiene propiedades no admitidas.');
            }
            $type = (string) ($field['type'] ?? '');
            if (!in_array($type, self::FIELD_TYPES, true)) throw new \InvalidArgumentException('Tipo de campo no admitido.');
            $labels = self::localizedText($field['label'] ?? $name);
            $label = $labels['es'];
            if (isset($field['required']) && !is_bool($field['required'])) throw new \InvalidArgumentException('La marca required debe ser booleana.');
            $max = $field['max_length'] ?? 300;
            if (!is_int($max) || $max < 1 || $max > 5000) throw new \InvalidArgumentException('Límite de texto fuera de rango.');
            if ($type !== 'repeater' && (isset($field['fields']) || isset($field['max_items']))) {
                throw new \InvalidArgumentException('Los campos anidados solo se admiten en repetidores.');
            }
            $item = ['type' => $type, 'label' => $label, 'labels' => $labels, 'required' => (bool) ($field['required'] ?? false), 'max_length' => $max];
            if (array_key_exists('default', $field)) $item['default'] = $field['default'];
            if ($type === 'repeater') {
                $maxItems = $field['max_items'] ?? 20;
                if (!is_int($maxItems) || $maxItems < 1 || $maxItems > 100) throw new \InvalidArgumentException('Cantidad máxima de filas fuera de rango.');
                $item['max_items'] = $maxItems;
                $item['fields'] = self::fieldMap($field['fields'] ?? null, $depth + 1);
                $item['default'] ??= [];
            }
            if (array_key_exists('default', $item)) self::assertDefault($item, $item['default']);
            $out[$name] = $item;
        }
        return $out;
    }

    private static function assertDefault(array $field, mixed $value): void
    {
        if ($field['type'] === 'repeater') {
            if (!is_array($value) || count($value) > $field['max_items']) throw new \InvalidArgumentException('Valor inicial del repetidor inválido.');
            foreach ($value as $row) {
                if (!is_array($row) || array_diff(array_keys($row), array_keys($field['fields']))) throw new \InvalidArgumentException('Fila inicial del repetidor inválida.');
                foreach ($field['fields'] as $name => $child) {
                    if (array_key_exists($name, $row)) self::assertDefault($child, $row[$name]);
                    elseif ($child['required'] && !array_key_exists('default', $child)) throw new \InvalidArgumentException('Falta un valor obligatorio en la fila inicial.');
                }
            }
            return;
        }
        if ($field['type'] === 'boolean') {
            if (!in_array($value, [true, false, 0, 1, '0', '1'], true)) throw new \InvalidArgumentException('Valor inicial booleano inválido.');
            return;
        }
        if (!is_string($value) && !is_numeric($value)) throw new \InvalidArgumentException('Valor inicial de texto inválido.');
        $text = trim(strip_tags((string) $value));
        if (mb_strlen($text) > $field['max_length'] || ($field['required'] && $text === '')) throw new \InvalidArgumentException('Valor inicial de texto fuera de contrato.');
        if ($field['type'] === 'time' && $text !== '' && !preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $text)) {
            throw new \InvalidArgumentException('Valor inicial de hora inválido.');
        }
    }

    private static function viewPath(string $appPath, mixed $path): string
    {
        if (!is_string($path) || !preg_match('~\A[a-zA-Z0-9_/-]+\.twig\z~', $path) || str_contains($path, '..')) {
            throw new \InvalidArgumentException('Ruta Twig de sección inválida.');
        }
        $base = realpath($appPath . '/views');
        $file = realpath($appPath . '/views/' . $path);
        if ($base === false || $file === false || !str_starts_with($file, $base . DIRECTORY_SEPARATOR) || !is_file($file)) {
            throw new \InvalidArgumentException('La vista debe existir dentro de views/ de la App.');
        }
        return $path;
    }

    private static function resources(string $appPath, mixed $resources): array
    {
        if (!is_array($resources)) throw new \InvalidArgumentException('Recursos de sección inválidos.');
        if (array_diff(array_keys($resources), ['style', 'script', 'editor_script'])) throw new \InvalidArgumentException('Grupo de recurso no admitido.');
        $out = ['style' => [], 'script' => [], 'editor_script' => []];
        foreach (['style' => 'css', 'script' => 'js', 'editor_script' => 'js'] as $kind => $extension) {
            foreach (($resources[$kind] ?? []) as $path) {
                if (!is_string($path) || !preg_match('~\A[a-zA-Z0-9_/-]+\.' . $extension . '\z~', $path) || str_contains($path, '..')) {
                    throw new \InvalidArgumentException('Recurso de sección fuera de formato.');
                }
                $base = realpath($appPath . '/assets');
                $file = realpath($appPath . '/assets/' . $path);
                if ($base === false || $file === false || !str_starts_with($file, $base . DIRECTORY_SEPARATOR) || !is_file($file)) {
                    throw new \InvalidArgumentException('El recurso debe existir dentro de assets/ de la App.');
                }
                $out[$kind][] = 'apps/' . basename($appPath) . '/assets/' . $path;
            }
        }
        return $out;
    }

    /** Validate posted fields while retaining stored unknowns for forward compatibility. */
    public static function normalize(array $definition, array $submitted, array $stored = []): array
    {
        $content = $stored;
        $errors = [];
        foreach ($definition['fields'] as $name => $field) {
            if (!array_key_exists($name, $submitted)) {
                if (array_key_exists($name, $stored)) continue;
                $default = $field['default'] ?? null;
                if ($default !== null) $content[$name] = self::normalizeField($field, $default, $errors, $name);
                elseif ($field['required']) $errors[$name] = 'Este campo es obligatorio.';
                continue;
            }
            $value = $submitted[$name];
            $clean = self::normalizeField($field, $value, $errors, $name);
            if (!isset($errors[$name])) $content[$name] = $clean;
        }
        foreach (array_diff(array_keys($submitted), array_keys($definition['fields'])) as $unknown) {
            if (!array_key_exists($unknown, $stored) || $submitted[$unknown] !== $stored[$unknown]) {
                $errors[(string) $unknown] = 'Campo no declarado en el esquema de esta sección.';
            }
        }
        return [$content, $errors];
    }

    private static function normalizeField(array $field, mixed $value, array &$errors, string $path): mixed
    {
        if ($field['type'] === 'boolean') return filter_var($value, FILTER_VALIDATE_BOOL) ? 1 : 0;
        if ($field['type'] === 'repeater') {
            if (!is_array($value) || count($value) > $field['max_items']) { $errors[$path] = 'La lista no es válida o supera el límite.'; return []; }
            $rows = [];
            foreach (array_values($value) as $index => $row) {
                if (!is_array($row)) { $errors[$path . '.' . $index] = 'La fila no es válida.'; continue; }
                [$normalized, $rowErrors] = self::normalize($field, $row);
                foreach ($rowErrors as $key => $message) $errors[$path . '.' . $index . '.' . $key] = $message;
                $rows[] = $normalized;
            }
            return $rows;
        }
        if (!is_string($value) && !is_numeric($value)) { $errors[$path] = 'Introduce texto válido.'; return ''; }
        $value = trim(strip_tags((string) $value));
        if ($field['type'] === 'time' && $value !== '' && !preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $value)) {
            $errors[$path] = 'Usa el formato de hora HH:MM.';
        }
        if (mb_strlen($value) > $field['max_length']) $errors[$path] = 'El texto supera el límite permitido.';
        if ($field['required'] && $value === '') $errors[$path] = 'Este campo es obligatorio.';
        return $value;
    }
}
