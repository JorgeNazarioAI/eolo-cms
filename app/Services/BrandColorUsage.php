<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class BrandColorUsage
{
    public static function collect(PDO $db, array $library): array
    {
        $usage = array_fill_keys(array_column($library['colors'], 'id'), []);
        if (!$usage) return $usage;

        foreach (BrandColorLibrary::globalOptions() as $token => $label) {
            self::add($usage, $library['assignments'][$token] ?? null, $label);
        }
        foreach ($library['palettes'] as $palette) {
            foreach ($palette['roles'] as $role => $id) {
                self::add($usage, $id, 'Paleta «' . $palette['name'] . '» · ' . BrandColorLibrary::ROLES[$role]);
            }
        }

        $sections = $db->query("SELECT p.title AS page_title, s.sort_order,
                COALESCE(r.settings_json, s.settings_json) AS settings_json
            FROM sections s JOIN pages p ON p.id = s.page_id
            LEFT JOIN reusable_sections r ON r.id = s.reusable_id
            WHERE s.type = 'two_column' AND s.deleted_at IS NULL AND p.deleted_at IS NULL
              AND JSON_EXTRACT(COALESCE(r.settings_json, s.settings_json), '$.color_refs') IS NOT NULL");
        foreach ($sections->fetchAll(PDO::FETCH_ASSOC) as $section) {
            self::addSection($usage, $section['settings_json'], $section['page_title'] . ' · Dos Columnas (' . ($section['sort_order'] + 1) . ')');
        }

        $blocks = $db->query("SELECT name, settings_json FROM reusable_sections
            WHERE type = 'two_column' AND JSON_EXTRACT(settings_json, '$.color_refs') IS NOT NULL");
        foreach ($blocks->fetchAll(PDO::FETCH_ASSOC) as $block) {
            self::addSection($usage, $block['settings_json'], 'Bloque global «' . $block['name'] . '»');
        }

        $drafts = $db->query('SELECT p.title, w.payload_json FROM page_working_versions w
            JOIN pages p ON p.id = w.page_id WHERE p.deleted_at IS NULL');
        while ($row = $drafts->fetch(PDO::FETCH_ASSOC)) {
            $draft = json_decode($row['payload_json'], true);
            foreach ($draft['sections'] ?? [] as $section) {
                if (($section['type'] ?? '') !== 'two_column' || !empty($section['deleted_at'])) continue;
                $position = (int) ($section['sort_order'] ?? 0) + 1;
                self::addSection($usage, (string) ($section['settings_json'] ?? '{}'), 'Borrador de «' . $row['title'] . '» · Dos Columnas (' . $position . ')');
            }
        }

        return array_map('array_values', $usage);
    }

    private static function addSection(array &$usage, string $settingsJson, string $label): void
    {
        $settings = json_decode($settingsJson, true);
        foreach (BrandColorLibrary::SECTION_FIELDS as $field) {
            self::add($usage, $settings['color_refs'][$field] ?? null, $label . ' · ' . BrandColorLibrary::ROLES[$field]);
        }
    }

    private static function add(array &$usage, mixed $id, string $label): void
    {
        if (is_string($id) && isset($usage[$id])) $usage[$id][$label] = $label;
    }
}
