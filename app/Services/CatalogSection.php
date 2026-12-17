<?php

declare (strict_types=1);
namespace App\Services;

final class CatalogSection
{
    public static function validate(array $content, array $settings): array
    {
        $settings = array_replace(CatalogDesign::DEFAULTS, $settings);
        $settings['inherit_catalog_design'] = !empty($settings['inherit_catalog_design']);
        $errors = [];
        foreach (['title' => 200, 'description' => 1500] as $key => $length) {
            $content[$key] = mb_substr(strip_tags(is_string($content[$key] ?? null) ? $content[$key] : ''), 0, $length);
        }
        if (!in_array($content['source'] ?? 'manual', ['manual', 'category', 'featured'], true)) {
            $errors['source'] = 'Selecciona una fuente válida.';
        }
        $refs = $content['product_refs'] ?? [];
        if (!is_array($refs)) {
            $refs = ['invalid'];
        }
        $refs = array_values(array_filter($refs, static fn($v) => $v !== ''));
        if (count($refs) > 100 || array_filter($refs, static fn($v) => !is_string($v) || !preg_match('/^[a-f0-9]{32}$/D', $v))) {
            $errors['product_refs'] = 'Selecciona productos del catálogo.';
        }
        $content['product_refs'] = array_values(array_unique(array_filter($refs, 'is_string')));
        if (!empty($content['category_ref']) && (!is_string($content['category_ref']) || !preg_match('/^[a-f0-9]{32}$/D', $content['category_ref']))) {
            $errors['category_ref'] = 'Selecciona una categoría válida.';
        }
        foreach ([
            'limit' => [1, 48, 12],
            'columns_mobile' => [1, 2, 1],
            'columns_tablet' => [1, 3, 2],
            'columns_desktop' => [1, 6, 3],
        ] as $key => [$min, $max, $fallback]) {
            $settings[$key] = max($min, min($max, (int) ($settings[$key] ?? $fallback)));
        }
        if (!in_array((string)($settings['radius'] ?? ''), ['0','8','12','20'], true)) $settings['radius'] = '12';
        foreach (['show_prices', 'show_summary', 'show_all'] as $key) {
            $settings[$key] = array_key_exists($key, $settings) ? !empty($settings[$key]) : $key !== 'show_all';
        }
        foreach ([
            'ratio' => ['1/1', '4/3', '3/4'],
            'fit' => ['contain', 'cover'],
            'density' => ['normal', 'compact', 'spacious'],
            'gap' => ['small', 'medium', 'large'],
            'order' => ['newest', 'oldest', 'title'],
            'action' => ['detail', 'contact'],
        ] as $key => $values) {
            if (!in_array($settings[$key] ?? '', $values, true)) {
                $settings[$key] = $values[0];
            }
        }
        foreach ([
            'background_color',
            'title_color',
            'body_color',
            'button_color',
        ] as $key) {
            $value = $settings[$key] ?? '';
            if (!is_string($value) || $value !== '' && !preg_match('/^#[a-f0-9]{6}$/iD', $value)) {
                $errors[$key] = 'Escribe un color de seis dígitos.';
            }
        }
        return [$content, $settings, $errors];
    }
}
