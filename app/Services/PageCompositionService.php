<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\PageCompositionContract;
use App\Core\SectionSchema;

/** Validation and manipulation of the flat, versioned storage projection. */
final class PageCompositionService
{
    /** @return array<string,string> field => error */
    public function validate(array $sections): array
    {
        $errors = [];
        $active = [];
        foreach ($sections as $row) {
            if (!is_array($row) || !empty($row['deleted_at'])) continue;
            $id = $this->key($row['id'] ?? null);
            if ($id === '') {
                $errors['id'] = 'Cada elemento necesita una identidad.';
                continue;
            }
            if (isset($active[$id])) $errors['id.' . $id] = 'La identidad está duplicada.';
            $active[$id] = $row;
        }
        if (count($active) > PageCompositionContract::MAX_NODES) {
            $errors['nodes'] = 'La página supera el límite de ' . PageCompositionContract::MAX_NODES . ' elementos.';
        }

        foreach ($active as $id => $row) {
            $type = (string) ($row['type'] ?? '');
            if (!SectionSchema::isPersistable($type)) {
                $errors['type.' . $id] = 'El tipo de sección no está registrado.';
                continue;
            }
            $parent = $this->key($row['parent_section_id'] ?? null);
            $slot = $row['parent_slot'] ?? null;
            if ($type === PageCompositionContract::ROW_TYPE) {
                if ($parent !== '' || $slot !== null && $slot !== '') {
                    $errors['parent.' . $id] = 'Una fila solo puede estar en el nivel principal.';
                }
                try {
                    PageCompositionContract::normalizeSettings($this->decodeObject($row['settings_json'] ?? []));
                } catch (\DomainException $error) {
                    $errors['settings.' . $id] = $error->getMessage();
                }
                continue;
            }
            if ($parent === '') {
                if ($slot !== null && $slot !== '') $errors['slot.' . $id] = 'Una sección principal no puede declarar columna.';
                continue;
            }
            $container = $active[$parent] ?? null;
            if ($container === null) {
                $errors['parent.' . $id] = 'La fila de destino no existe en esta página.';
                continue;
            }
            if ((string) ($container['type'] ?? '') !== PageCompositionContract::ROW_TYPE) {
                $errors['parent.' . $id] = 'El elemento elegido no admite secciones hijas.';
                continue;
            }
            if (isset($row['page_id'], $container['page_id']) && (int) $row['page_id'] !== (int) $container['page_id']) {
                $errors['parent.' . $id] = 'La fila de destino pertenece a otra página.';
            }
            // An inactive App section keeps its opaque persisted identity so
            // deactivating an App does not make its page unpublishable. It is
            // retained in-place but cannot be moved into a row while its SDK
            // contract is unavailable.
            if (!PageCompositionContract::allowsChild($type)
                && (!SectionSchema::isOpaqueAppType($type) || SectionSchema::definition($type) !== null)) {
                $errors['type.' . $id] = 'Este tipo de sección no declara compatibilidad con columnas.';
            }
            $settings = PageCompositionContract::defaults();
            try {
                $settings = PageCompositionContract::normalizeSettings($this->decodeObject($container['settings_json'] ?? []));
            } catch (\DomainException $error) {
                $errors['settings.' . $parent] = $error->getMessage();
            }
            $slot = is_string($slot) ? $slot : '';
            $allowedSlots = $settings['columns'] === 1 ? ['column_1'] : PageCompositionContract::SLOTS;
            if (!in_array($slot, $allowedSlots, true)) {
                $errors['slot.' . $id] = 'La columna no existe en la fila de destino.';
            }
        }

        // Explicit cycle detection remains even though v2 currently allows only
        // one row level; it protects imports and future contract extensions.
        foreach ($active as $id => $row) {
            $seen = [];
            $cursor = $id;
            $depth = 0;
            while (true) {
                if (isset($seen[$cursor])) {
                    $errors['cycle.' . $id] = 'La composición contiene un ciclo.';
                    break;
                }
                $seen[$cursor] = true;
                $parent = $this->key($active[$cursor]['parent_section_id'] ?? null);
                if ($parent === '') break;
                if (!isset($active[$parent])) break;
                $depth++;
                if ($depth > PageCompositionContract::MAX_DEPTH) {
                    $errors['depth.' . $id] = 'La composición supera la profundidad permitida.';
                    break;
                }
                $cursor = $parent;
            }
        }

        return $errors;
    }

    public function assertValid(array $sections): void
    {
        $errors = $this->validate($sections);
        if ($errors) throw new \DomainException(reset($errors));
    }

    /** Build top-level items and row columns without changing the stored rows. */
    public function tree(array $sections): array
    {
        $rows = array_values(array_filter($sections, static fn ($row) => is_array($row) && empty($row['deleted_at'])));
        usort($rows, static fn (array $a, array $b) => [(int) ($a['sort_order'] ?? 0), (int) ($a['id'] ?? 0)] <=> [(int) ($b['sort_order'] ?? 0), (int) ($b['id'] ?? 0)]);
        $this->assertValid($rows);

        $children = [];
        $top = [];
        foreach ($rows as $row) {
            $parent = $this->key($row['parent_section_id'] ?? null);
            if ($parent === '') {
                $top[] = $row;
                continue;
            }
            $slot = (string) ($row['parent_slot'] ?? '');
            $children[$parent][$slot][] = $row;
        }

        foreach ($top as &$item) {
            if ((string) ($item['type'] ?? '') !== PageCompositionContract::ROW_TYPE) continue;
            $settings = PageCompositionContract::normalizeSettings($this->decodeObject($item['settings_json'] ?? []));
            $item['composition_settings'] = $settings;
            $item['columns'] = [
                'column_1' => $children[(string) $item['id']]['column_1'] ?? [],
                'column_2' => $settings['columns'] === 2 ? ($children[(string) $item['id']]['column_2'] ?? []) : [],
            ];
        }
        unset($item);
        return $top;
    }

    /** Add an unsaved row to a working payload; its negative ID is draft-local. */
    public function addRow(array &$sections, array $settings = []): int
    {
        $settings = PageCompositionContract::normalizeSettings($settings ?: PageCompositionContract::defaults());
        $id = $this->nextDraftId($sections);
        $order = -1;
        foreach ($sections as $row) {
            if (empty($row['deleted_at']) && empty($row['parent_section_id'])) $order = max($order, (int) ($row['sort_order'] ?? -1));
        }
        $pageId = null;
        foreach ($sections as $row) if (!empty($row['page_id'])) { $pageId = (int) $row['page_id']; break; }
        $sections[] = [
            'id' => $id, 'page_id' => $pageId, 'type' => PageCompositionContract::ROW_TYPE,
            'title' => null, 'sort_order' => $order + 1, 'is_enabled' => 1,
            'parent_section_id' => null, 'parent_slot' => null,
            'content_json' => '{}', 'settings_json' => json_encode($settings, JSON_THROW_ON_ERROR),
            'deleted_at' => null,
        ];
        return $id;
    }

    /** Move a leaf or a top-level row to a sibling position or row column. */
    public function move(array &$sections, int $id, ?int $parentId, ?string $slot, ?int $position = null): void
    {
        $index = $this->indexById($sections, $id);
        $row = $sections[$index];
        $type = (string) ($row['type'] ?? '');
        if ($type === PageCompositionContract::ROW_TYPE && $parentId !== null) {
            throw new \DomainException('Una fila no puede moverse dentro de otra fila.');
        }
        if ($parentId === null) {
            if ($slot !== null && $slot !== '') throw new \DomainException('Una sección principal no admite columna.');
            $slot = null;
        } else {
            $parentIndex = $this->indexById($sections, $parentId);
            $parent = $sections[$parentIndex];
            if ((string) ($parent['type'] ?? '') !== PageCompositionContract::ROW_TYPE) throw new \DomainException('El destino no es una fila.');
            if ($type === PageCompositionContract::ROW_TYPE || !PageCompositionContract::allowsChild($type)) throw new \DomainException('Este tipo no puede colocarse en columnas.');
            if (isset($row['page_id'], $parent['page_id']) && (int) $row['page_id'] !== (int) $parent['page_id']) throw new \DomainException('El destino pertenece a otra página.');
            $settings = PageCompositionContract::normalizeSettings($this->decodeObject($parent['settings_json'] ?? []));
            $allowedSlots = $settings['columns'] === 1 ? ['column_1'] : PageCompositionContract::SLOTS;
            if (!in_array($slot, $allowedSlots, true)) throw new \DomainException('Selecciona una columna existente.');
        }
        $oldGroup = [$row['parent_section_id'] ?? null, $row['parent_slot'] ?? null];
        $sections[$index]['parent_section_id'] = $parentId;
        $sections[$index]['parent_slot'] = $slot;
        $this->placeInGroup($sections, $id, $parentId, $slot, $position);
        $this->renumberGroup($sections, $oldGroup[0] === null ? null : (int) $oldGroup[0], $oldGroup[1] === null ? null : (string) $oldGroup[1]);
        $this->assertValid($sections);
    }

    /** Reorder exactly one sibling group, rejecting partial client payloads. */
    public function reorder(array &$sections, array $ids, ?int $parentId = null, ?string $slot = null): void
    {
        $expected = [];
        foreach ($sections as $row) {
            if (!empty($row['deleted_at'])) continue;
            if ($this->nullableInt($row['parent_section_id'] ?? null) !== $parentId) continue;
            if (($row['parent_slot'] ?? null) !== $slot) continue;
            $expected[] = (int) $row['id'];
        }
        $ids = array_values(array_map('intval', $ids));
        if (count($ids) !== count($expected) || count(array_unique($ids)) !== count($ids) || array_diff($ids, $expected) || array_diff($expected, $ids)) {
            throw new \DomainException('El orden debe incluir exactamente todos los elementos de este grupo.');
        }
        $positions = array_flip($ids);
        foreach ($sections as &$row) if (isset($positions[(int) ($row['id'] ?? 0)])) $row['sort_order'] = $positions[(int) $row['id']];
        unset($row);
        $this->assertValid($sections);
    }

    /** Duplicate one leaf or a row and its direct children with new draft IDs. */
    public function duplicate(array &$sections, int $id): int
    {
        $index = $this->indexById($sections, $id);
        $source = $sections[$index];
        if (!empty($source['deleted_at'])) throw new \DomainException('Restaura primero el elemento.');
        $isRow = (string) ($source['type'] ?? '') === PageCompositionContract::ROW_TYPE;
        $originalId = (int) $source['id'];
        $newId = $this->nextDraftId($sections);
        $copy = $source;
        $copy['id'] = $newId;
        $copy['deleted_at'] = null;
        $copy['sort_order'] = (int) ($source['sort_order'] ?? 0) + 1;
        $sections[] = $copy;
        if ($isRow) {
            foreach ($sections as $child) {
                if ($this->nullableInt($child['parent_section_id'] ?? null) !== $originalId || !empty($child['deleted_at'])) continue;
                $childCopy = $child;
                $childCopy['id'] = $this->nextDraftId($sections);
                $childCopy['parent_section_id'] = $newId;
                $childCopy['sort_order'] = (int) ($child['sort_order'] ?? 0);
                $sections[] = $childCopy;
            }
        } else {
            $this->placeInGroup($sections, $newId, $this->nullableInt($copy['parent_section_id'] ?? null), isset($copy['parent_slot']) ? (string) $copy['parent_slot'] : null, (int) $copy['sort_order']);
        }
        $this->renumberGroup($sections, $this->nullableInt($copy['parent_section_id'] ?? null), isset($copy['parent_slot']) ? (string) $copy['parent_slot'] : null);
        $this->assertValid($sections);
        return $newId;
    }

    public function deleteSubtree(array &$sections, int $id, bool $permanent = false): void
    {
        $index = $this->indexById($sections, $id);
        $targets = [(int) $sections[$index]['id'] => true];
        if ((string) ($sections[$index]['type'] ?? '') === PageCompositionContract::ROW_TYPE) {
            foreach ($sections as $row) if ($this->nullableInt($row['parent_section_id'] ?? null) === $id) $targets[(int) $row['id']] = true;
        }
        if ($permanent) {
            $sections = array_values(array_filter($sections, static fn ($row) => !isset($targets[(int) ($row['id'] ?? 0)])));
        } else {
            foreach ($sections as &$row) if (isset($targets[(int) ($row['id'] ?? 0)])) $row['deleted_at'] = date('Y-m-d H:i:s');
            unset($row);
        }
    }

    public function restoreSubtree(array &$sections, int $id): void
    {
        $index = $this->indexById($sections, $id);
        if ((string) ($sections[$index]['type'] ?? '') === PageCompositionContract::ROW_TYPE) {
            foreach ($sections as &$row) {
                if ((int) ($row['parent_section_id'] ?? 0) === $id) $row['deleted_at'] = null;
            }
            unset($row);
        } elseif (!empty($sections[$index]['parent_section_id'])) {
            $parentId = (int) $sections[$index]['parent_section_id'];
            foreach ($sections as $parent) {
                if ((int) ($parent['id'] ?? 0) === $parentId && !empty($parent['deleted_at'])) {
                    throw new \DomainException('Restaura primero la fila que contiene esta sección.');
                }
            }
        }
        $sections[$index]['deleted_at'] = null;
        $this->assertValid($sections);
    }

    /** Merge structural state only, preserving later text/content edits. */
    public function applyStructure(array $sections, string $json): array
    {
        $snapshot = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($snapshot)) throw new \DomainException('No se pudo leer el estado estructural.');
        $byId = [];
        foreach ($snapshot as $row) if (is_array($row) && isset($row['id'])) $byId[(string) $row['id']] = $row;
        foreach ($sections as &$row) {
            $id = (string) ($row['id'] ?? '');
            if (!isset($byId[$id])) {
                if (isset($row['id'])) $row['deleted_at'] = date('Y-m-d H:i:s');
                continue;
            }
            foreach (['type', 'parent_section_id', 'parent_slot', 'sort_order', 'settings_json', 'is_enabled', 'deleted_at'] as $key) {
                if (!array_key_exists($key, $byId[$id])) continue;
                if ($key === 'settings_json' && $byId[$id][$key] === null) continue;
                $row[$key] = $byId[$id][$key];
            }
            unset($byId[$id]);
        }
        unset($row);
        if ($byId) throw new \DomainException('El historial estructural no coincide con el borrador actual.');
        $this->assertValid($sections);
        return $sections;
    }

    public function structureJson(array $sections): string
    {
        $state = [];
        foreach ($sections as $row) {
            if (!is_array($row) || !isset($row['id'])) continue;
            $state[] = [
                'id' => (int) $row['id'], 'type' => (string) ($row['type'] ?? ''),
                'parent_section_id' => $this->nullableInt($row['parent_section_id'] ?? null),
                'parent_slot' => $row['parent_slot'] ?? null,
                'sort_order' => (int) ($row['sort_order'] ?? 0),
                'is_enabled' => (int) ($row['is_enabled'] ?? 1),
                // Child block styling/content must not be rolled back when a
                // later structural operation is undone. Only row settings are
                // part of the structure state.
                'settings_json' => (string) ($row['type'] ?? '') === PageCompositionContract::ROW_TYPE
                    ? ($row['settings_json'] ?? '{}') : null,
                'deleted_at' => $row['deleted_at'] ?? null,
            ];
        }
        return json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function placeInGroup(array &$sections, int $id, ?int $parentId, ?string $slot, ?int $position): void
    {
        $siblings = [];
        foreach ($sections as $row) {
            if (!empty($row['deleted_at']) || (int) ($row['id'] ?? 0) === $id) continue;
            if ($this->nullableInt($row['parent_section_id'] ?? null) === $parentId && ($row['parent_slot'] ?? null) === $slot) $siblings[] = $row;
        }
        usort($siblings, static fn (array $a, array $b) => [(int) ($a['sort_order'] ?? 0), (int) ($a['id'] ?? 0)] <=> [(int) ($b['sort_order'] ?? 0), (int) ($b['id'] ?? 0)]);
        $insertAt = $position === null ? count($siblings) : max(0, min($position, count($siblings)));
        array_splice($siblings, $insertAt, 0, [['id' => $id]]);
        foreach ($siblings as $order => $sibling) foreach ($sections as &$row) {
            if ((int) ($row['id'] ?? 0) === (int) $sibling['id']) { $row['sort_order'] = $order; break; }
        }
        unset($row);
    }

    private function renumberGroup(array &$sections, ?int $parentId, ?string $slot): void
    {
        $siblings = [];
        foreach ($sections as $row) {
            if (!empty($row['deleted_at'])) continue;
            if ($this->nullableInt($row['parent_section_id'] ?? null) === $parentId && ($row['parent_slot'] ?? null) === $slot) $siblings[] = $row;
        }
        usort($siblings, static fn (array $a, array $b) => [(int) ($a['sort_order'] ?? 0), (int) ($a['id'] ?? 0)] <=> [(int) ($b['sort_order'] ?? 0), (int) ($b['id'] ?? 0)]);
        foreach ($siblings as $order => $sibling) foreach ($sections as &$row) {
            if ((int) ($row['id'] ?? 0) === (int) $sibling['id']) { $row['sort_order'] = $order; break; }
        }
        unset($row);
    }

    private function indexById(array $sections, int $id): int
    {
        foreach ($sections as $index => $row) if ((int) ($row['id'] ?? 0) === $id) return $index;
        throw new \DomainException('El elemento ya no está en el borrador.');
    }

    private function nextDraftId(array $sections): int
    {
        $minimum = 0;
        foreach ($sections as $row) $minimum = min($minimum, (int) ($row['id'] ?? 0));
        return $minimum - 1;
    }

    private function key(mixed $id): string
    {
        if ($id === null || $id === '' || $id === 0 || $id === '0') return '';
        if (is_int($id) || (is_string($id) && preg_match('/\A-?\d+\z/', $id))) return (string) (int) $id;
        return '';
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') return null;
        return is_numeric($value) ? (int) $value : null;
    }

    private function decodeObject(mixed $value): array
    {
        if (is_array($value)) return $value;
        if (is_object($value)) return (array) $value;
        if (!is_string($value) || $value === '') return [];
        try { $decoded = json_decode($value, true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new \DomainException('Los ajustes de la fila no contienen JSON válido.'); }
        if (!is_array($decoded)) throw new \DomainException('Los ajustes de la fila deben ser un objeto JSON.');
        return $decoded;
    }
}
