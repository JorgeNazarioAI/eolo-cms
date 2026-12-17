<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\PageCompositionService;

/** Builds a bounded render tree while keeping section rendering on its legacy presenter. */
final class PageCompositionPresenter
{
    private PageCompositionService $composition;
    private SectionPresenter $sections;

    public function __construct(?PageCompositionService $composition = null, ?SectionPresenter $sections = null)
    {
        $this->composition = $composition ?? new PageCompositionService();
        $this->sections = $sections ?? new SectionPresenter();
    }

    /** @param array<object|array<string,mixed>> $rawSections */
    public function present(array $rawSections, bool $includeDraftProducts = false): array
    {
        $rows = array_map(static fn ($row): array => is_object($row) ? get_object_vars($row) : $row, $rawSections);
        try {
            $this->composition->assertValid($rows);
            $tree = $this->composition->tree($rows);
        } catch (\DomainException) {
            // A malformed composition must not hide historical leaf content.
            // Degrade to the safe, familiar flat list; never render a guessed tree.
            return $this->presentFlat($rows, $includeDraftProducts);
        }

        $leaves = [];
        $collect = static function (array $nodes) use (&$collect, &$leaves): void {
            foreach ($nodes as $node) {
                if (empty($node['is_enabled'])) continue;
                if (($node['type'] ?? '') === PageCompositionContract::ROW_TYPE) {
                    foreach ((array) ($node['columns'] ?? []) as $children) $collect((array) $children);
                } else {
                    $leaves[] = $node;
                }
            }
        };
        $collect($tree);
        $presented = $this->presentLeafRows($leaves, $includeDraftProducts);

        $build = static function (array $nodes) use (&$build, $presented): array {
            $out = [];
            foreach ($nodes as $node) {
                if (empty($node['is_enabled'])) continue;
                if (($node['type'] ?? '') !== PageCompositionContract::ROW_TYPE) {
                    $leaf = $presented[(int) ($node['id'] ?? 0)] ?? null;
                    if ($leaf !== null) $out[] = $leaf;
                    continue;
                }

                $settings = $node['composition_settings'] ?? PageCompositionContract::defaults();
                $columns = [];
                $responsiveCss = '';
                foreach ((array) ($node['columns'] ?? []) as $slot => $children) {
                    $columns[$slot] = $build((array) $children);
                    foreach ($columns[$slot] as $child) $responsiveCss .= (string) ($child['responsive_css'] ?? '');
                }
                $out[] = [
                    'id' => (int) $node['id'],
                    'type' => PageCompositionContract::ROW_TYPE,
                    'is_enabled' => true,
                    'composition_settings' => $settings,
                    'columns' => $columns,
                    'responsive_css' => $responsiveCss,
                ];
            }
            return $out;
        };

        return $build($tree);
    }

    /** Flatten a rendered tree for audits that inspect semantic content only. */
    public static function flatten(array $tree): array
    {
        $flat = [];
        foreach ($tree as $node) {
            if (($node['type'] ?? '') !== PageCompositionContract::ROW_TYPE) {
                $flat[] = $node;
                continue;
            }
            foreach ((array) ($node['columns'] ?? []) as $children) {
                array_push($flat, ...self::flatten((array) $children));
            }
        }
        return $flat;
    }

    private function presentFlat(array $rows, bool $includeDraftProducts = false): array
    {
        $leaves = array_values(array_filter($rows, static fn (array $row): bool =>
            ($row['type'] ?? '') !== PageCompositionContract::ROW_TYPE && empty($row['deleted_at']) && !empty($row['is_enabled'])
        ));
        return array_values($this->presentLeafRows($leaves, $includeDraftProducts));
    }

    private function presentLeafRows(array $rows, bool $includeDraftProducts = false): array
    {
        $objects = [];
        foreach ($rows as $row) {
            if (($row['type'] ?? '') === PageCompositionContract::ROW_TYPE) continue;
            if (isset($row['content']) && is_object($row['content'])) {
                $content = $row['content'];
            } else {
                $content = json_decode((string) ($row['content_json'] ?? '{}'));
            }
            if (!is_object($content)) $content = (object) [];
            if (isset($row['settings']) && is_object($row['settings'])) {
                $settings = $row['settings'];
            } else {
                $settings = json_decode((string) ($row['settings_json'] ?? '{}'));
            }
            if (!is_object($settings)) $settings = (object) [];
            $row['content'] = $content;
            $row['settings'] = $settings;
            $objects[] = (object) $row;
        }
        $result = $this->sections->present($objects, $includeDraftProducts);
        $byId = [];
        foreach ($result as $section) $byId[(int) ($section['id'] ?? 0)] = $section;
        return $byId;
    }
}
