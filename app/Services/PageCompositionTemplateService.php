<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\PageCompositionContract;
use App\Core\SectionMedia;
use App\Core\SectionSchema;
use App\Models\MediaModel;
use App\Models\ReusableSectionModel;
use PDO;

/** Versioned, copy-first library for bounded page compositions. */
final class PageCompositionTemplateService
{
    private PDO $pdo;
    private PageRevisionService $revisions;
    private PageCompositionService $composition;
    private SectionClipboardService $clipboard;

    public function __construct(?Database $db = null, ?SectionClipboardService $clipboard = null)
    {
        $db ??= Database::getInstance();
        $this->pdo = $db->getPdo();
        $this->revisions = new PageRevisionService($db);
        $this->composition = new PageCompositionService();
        $this->clipboard = $clipboard ?? new SectionClipboardService(new MediaModel());
    }

    public function list(bool $includeArchived = false): array
    {
        $where = $includeArchived ? '' : ' WHERE t.archived_at IS NULL';
        $statement = $this->pdo->query('SELECT t.* FROM page_composition_templates t' . $where . ' ORDER BY t.category,t.name,t.id');
        $templates = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (!$templates) return [];

        $ids = array_map(static fn (array $row): int => (int) $row['id'], $templates);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $history = $this->pdo->prepare("SELECT template_id,version,schema_version,created_by,created_at FROM page_composition_template_versions WHERE template_id IN ({$marks}) ORDER BY template_id,version DESC");
        $history->execute($ids);
        $byTemplate = [];
        foreach ($history->fetchAll(PDO::FETCH_ASSOC) as $version) $byTemplate[(int) $version['template_id']][] = $version;

        foreach ($templates as &$template) {
            $doc = $this->decodeDocument((string) $template['composition_json']);
            $template['id'] = (int) $template['id'];
            $template['version'] = (int) $template['version'];
            $template['preview'] = $this->preview($doc);
            $template['history'] = $byTemplate[$template['id']] ?? [];
            $template['missing_media'] = $this->missingMedia($doc);
            $template['missing_apps'] = $this->missingApps($doc);
        }
        unset($template);
        return $templates;
    }

    public function saveFromRow(
        int $pageId,
        int $rowId,
        int $userId,
        string $name,
        string $category,
        string $description = '',
        ?int $templateId = null,
        ?int $expectedVersion = null,
        bool $preserveGlobalLinks = false,
    ): array {
        $name = trim($name);
        $category = trim($category) ?: 'general';
        $description = trim($description);
        if ($name === '' || mb_strlen($name) > 150 || mb_strlen($category) > 80 || mb_strlen($description) > 500) {
            throw new \DomainException('El nombre, la categoría o la descripción superan los límites permitidos.');
        }
        $working = $this->revisions->working($pageId);
        if (!$working) throw new \DomainException('No se pudo abrir el borrador de la página.');
        $this->composition->assertValid($working['sections'] ?? []);
        $nodes = $this->sourceNodes($working['sections'] ?? [], $rowId, $preserveGlobalLinks);
        $document = ['schema_version' => PageCompositionContract::VERSION, 'nodes' => $nodes];
        $json = json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > 2_000_000) throw new \DomainException('La composición supera el máximo de 2 MB.');
        $this->validateDocument($document, false);

        $this->pdo->beginTransaction();
        try {
            if ($templateId !== null) {
                if ($expectedVersion === null || $expectedVersion < 1) {
                    throw new \DomainException('Recarga la plantilla y confirma su versión antes de actualizarla.');
                }
                $select = $this->pdo->prepare('SELECT version FROM page_composition_templates WHERE id=? FOR UPDATE');
                $select->execute([$templateId]);
                $current = $select->fetchColumn();
                if ($current === false) throw new \DomainException('La plantilla ya no existe.');
                if ($expectedVersion !== null && (int) $current !== $expectedVersion) throw new \DomainException('La plantilla cambió en otra sesión; vuelve a cargarla.');
                $version = (int) $current + 1;
                $update = $this->pdo->prepare('UPDATE page_composition_templates SET name=?,category=?,description=?,schema_version=?,version=?,composition_json=?,updated_by=?,archived_at=NULL WHERE id=? AND version=?');
                $update->execute([$name, $category, $description, PageCompositionContract::VERSION, $version, $json, $userId, $templateId, (int) $current]);
                if ($update->rowCount() !== 1) throw new \DomainException('La plantilla cambió en otra sesión; vuelve a cargarla.');
            } else {
                $version = 1;
                $insert = $this->pdo->prepare('INSERT INTO page_composition_templates (name,category,description,schema_version,version,composition_json,created_by,updated_by) VALUES (?,?,?,?,?,?,?,?)');
                $insert->execute([$name, $category, $description, PageCompositionContract::VERSION, $version, $json, $userId, $userId]);
                $templateId = (int) $this->pdo->lastInsertId();
            }
            $this->pdo->prepare('INSERT INTO page_composition_template_versions (template_id,version,schema_version,composition_json,created_by) VALUES (?,?,?,?,?)')
                ->execute([$templateId, $version, PageCompositionContract::VERSION, $json, $userId]);
            $this->pdo->commit();
            return ['id' => $templateId, 'version' => $version, 'preview' => $this->preview($document)];
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    /** Add a validated independent composition to an editable working payload. */
    public function appendToDraft(array &$draft, int $templateId, string $mode = 'copy', array $substitutions = []): array
    {
        if (!in_array($mode, ['copy', 'linked'], true)) throw new \DomainException('Elige una copia independiente o conservar vínculos globales.');
        $template = $this->get($templateId);
        if (!$template || $template['archived_at'] !== null) throw new \DomainException('La plantilla no está disponible.');
        $document = $this->decodeDocument($template['composition_json']);
        // Media mappings and substitutions must be applied before the full
        // clipboard validator checks the new target database references.
        $this->validateDocument($document, false);

        $nodes = $document['nodes'];
        $idMap = $this->mediaIdMap($document, $substitutions);
        $missingApps = $this->missingApps($document);

        $pageId = (int) ($draft['page']['id'] ?? 0);
        if ($pageId < 1) throw new \DomainException('El borrador no identifica su página.');
        $sections = &$draft['sections'];
        if (count(array_filter($sections, static fn (array $row): bool => empty($row['deleted_at']))) + count($nodes) > PageCompositionContract::MAX_NODES) {
            throw new \DomainException('La página superaría el límite de ' . PageCompositionContract::MAX_NODES . ' elementos.');
        }

        $rowNode = null;
        foreach ($nodes as $node) if (($node['type'] ?? '') === PageCompositionContract::ROW_TYPE) { $rowNode = $node; break; }
        if ($rowNode === null) throw new \DomainException('La plantilla no contiene una fila de composición.');
        $rowId = $this->nextDraftId($sections);
        $rootOrder = $this->nextOrder($sections, null, null);
        $sections[] = [
            'id' => $rowId, 'page_id' => $pageId, 'title' => null,
            'type' => PageCompositionContract::ROW_TYPE, 'sort_order' => $rootOrder,
            'is_enabled' => (int) ($rowNode['is_enabled'] ?? 1), 'parent_section_id' => null, 'parent_slot' => null,
            'content_json' => '{}',
            'settings_json' => json_encode(PageCompositionContract::normalizeSettings((array) ($rowNode['settings'] ?? [])), JSON_THROW_ON_ERROR),
            'deleted_at' => null,
        ];

        $childOrder = ['column_1' => 0, 'column_2' => 0];
        $globalModel = new ReusableSectionModel();
        foreach ($nodes as $node) {
            if (($node['type'] ?? '') === PageCompositionContract::ROW_TYPE) continue;
            $type = (string) ($node['type'] ?? '');
            $content = $node['content'] ?? null;
            $settings = $node['settings'] ?? null;
            if (!is_array($content) || !is_array($settings)) throw new \DomainException('La plantilla contiene datos de sección inválidos.');
            if ($idMap) {
                $content = json_decode(
                    SectionMedia::remapJson(json_encode($content, JSON_THROW_ON_ERROR), $idMap),
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );
                $settings = json_decode(
                    SectionMedia::remapJson(json_encode($settings, JSON_THROW_ON_ERROR), $idMap),
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );
            }
            $entry = ['type' => $type, 'content' => $content, 'settings' => $settings];
            $validated = $this->clipboard->validate(json_encode($entry, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $contentJson = json_encode($validated['content'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $settingsJson = json_encode($validated['settings'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $slot = (string) ($node['parent_slot'] ?? 'column_1');
            if (!in_array($slot, PageCompositionContract::SLOTS, true)) throw new \DomainException('La plantilla apunta a una columna inexistente.');
            $id = $this->nextDraftId($sections);
            $row = [
                'id' => $id, 'page_id' => $pageId, 'title' => null, 'type' => $type,
                'sort_order' => $childOrder[$slot]++, 'is_enabled' => (int) ($node['is_enabled'] ?? 1),
                'parent_section_id' => $rowId, 'parent_slot' => $slot,
                'content_json' => $contentJson, 'settings_json' => $settingsJson, 'deleted_at' => null,
                'reusable_id' => null, 'reusable_version' => null,
            ];
            if ($mode === 'linked' && !empty($node['reusable_id'])) {
                $block = $globalModel->getById((int) $node['reusable_id']);
                if (!$block) throw new \DomainException('No existe uno de los componentes globales vinculados; inserta una copia independiente.');
                PageRevisionService::attachGlobal($row, (array) $block);
            }
            $sections[] = $row;
        }
        $this->composition->assertValid($sections);
        return ['row_id' => $rowId, 'missing_apps' => $missingApps];
    }

    public function archive(int $templateId, int $expectedVersion): bool
    {
        $statement = $this->pdo->prepare('UPDATE page_composition_templates SET archived_at=NOW() WHERE id=? AND version=? AND archived_at IS NULL');
        $statement->execute([$templateId, $expectedVersion]);
        return $statement->rowCount() === 1;
    }

    /** Restore an immutable prior version as a new current version. */
    public function restoreVersion(int $templateId, int $targetVersion, int $expectedVersion, int $userId): int
    {
        $this->pdo->beginTransaction();
        try {
            $current = $this->pdo->prepare('SELECT version FROM page_composition_templates WHERE id=? AND archived_at IS NULL FOR UPDATE');
            $current->execute([$templateId]);
            $version = $current->fetchColumn();
            if ($version === false || (int) $version !== $expectedVersion) throw new \DomainException('La plantilla cambió en otra sesión.');
            $snapshot = $this->pdo->prepare('SELECT schema_version,composition_json FROM page_composition_template_versions WHERE template_id=? AND version=?');
            $snapshot->execute([$templateId, $targetVersion]);
            $row = $snapshot->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new \DomainException('Esa versión de plantilla ya no existe.');
            $document = $this->decodeDocument((string) $row['composition_json']);
            $this->validateDocument($document, false);
            $next = (int) $version + 1;
            $this->pdo->prepare('UPDATE page_composition_templates SET composition_json=?,schema_version=?,version=?,updated_by=? WHERE id=?')
                ->execute([$row['composition_json'], (int) $row['schema_version'], $next, $userId, $templateId]);
            $this->pdo->prepare('INSERT INTO page_composition_template_versions (template_id,version,schema_version,composition_json,created_by) VALUES (?,?,?,?,?)')
                ->execute([$templateId, $next, (int) $row['schema_version'], $row['composition_json'], $userId]);
            $this->pdo->commit();
            return $next;
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    private function sourceNodes(array $sections, int $rowId, bool $preserveGlobalLinks): array
    {
        $byId = [];
        foreach ($sections as $row) $byId[(int) ($row['id'] ?? 0)] = $row;
        $row = $byId[$rowId] ?? null;
        if (!$row || ($row['type'] ?? '') !== PageCompositionContract::ROW_TYPE || !empty($row['deleted_at'])) {
            throw new \DomainException('Selecciona una fila activa del borrador.');
        }
        $nodes = [[
            'key' => 'row', 'type' => PageCompositionContract::ROW_TYPE,
            'parent_key' => null, 'parent_slot' => null, 'sort_order' => 0,
            'is_enabled' => (int) ($row['is_enabled'] ?? 1),
            'settings' => PageCompositionContract::normalizeSettings($this->decodeObject((string) ($row['settings_json'] ?? '{}'))),
            'content' => [],
        ]];
        $children = array_values(array_filter($sections, static fn (array $child): bool =>
            (int) ($child['parent_section_id'] ?? 0) === $rowId && empty($child['deleted_at'])
        ));
        usort($children, static fn (array $a, array $b): int =>
            [(string) ($a['parent_slot'] ?? ''), (int) ($a['sort_order'] ?? 0), (int) ($a['id'] ?? 0)]
            <=> [(string) ($b['parent_slot'] ?? ''), (int) ($b['sort_order'] ?? 0), (int) ($b['id'] ?? 0)]
        );
        $slotOrder = ['column_1' => 0, 'column_2' => 0];
        foreach ($children as $index => $child) {
            $type = (string) ($child['type'] ?? '');
            $content = $this->decodeObject((string) ($child['content_json'] ?? '{}'));
            $settings = $this->decodeObject((string) ($child['settings_json'] ?? '{}'));
            $validated = $this->clipboard->validate(json_encode([
                'type' => $type, 'content' => $content, 'settings' => $settings,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $slot = (string) ($child['parent_slot'] ?? '');
            $node = [
                'key' => 'section_' . ($index + 1), 'type' => $type,
                'parent_key' => 'row', 'parent_slot' => $slot,
                'sort_order' => $slotOrder[$slot] ?? 0,
                'is_enabled' => (int) ($child['is_enabled'] ?? 1),
                'content' => $validated['content'], 'settings' => $validated['settings'],
            ];
            if ($preserveGlobalLinks && !empty($child['reusable_id'])) {
                $node['reusable_id'] = (int) $child['reusable_id'];
                $node['reusable_version'] = (int) ($child['reusable_version'] ?? 0);
            }
            if (isset($slotOrder[$slot])) $slotOrder[$slot]++;
            $nodes[] = $node;
        }
        return $nodes;
    }

    private function get(int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM page_composition_templates WHERE id=?');
        $statement->execute([$id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function decodeDocument(string $json): array
    {
        if ($json === '' || strlen($json) > 2_000_000) throw new \DomainException('La plantilla está vacía o supera 2 MB.');
        try { $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new \DomainException('La plantilla contiene JSON inválido.'); }
        if (!is_array($data)) throw new \DomainException('La plantilla debe contener un objeto.');
        $this->validateDocument($data, false);
        return $data;
    }

    private function validateDocument(array $document, bool $strictSchema): void
    {
        if (($document['schema_version'] ?? null) !== PageCompositionContract::VERSION || !is_array($document['nodes'] ?? null)) {
            throw new \DomainException('La versión o la estructura de la plantilla no es compatible.');
        }
        $nodes = $document['nodes'];
        if (!$nodes || count($nodes) > PageCompositionContract::MAX_NODES) throw new \DomainException('La plantilla debe contener entre 1 y ' . PageCompositionContract::MAX_NODES . ' elementos.');
        $keys = [];
        $rows = 0;
        foreach ($nodes as $node) {
            if (!is_array($node) || !is_string($node['key'] ?? null) || !preg_match('/\A[a-z][a-z0-9_]{0,39}\z/', $node['key'])
                || isset($keys[$node['key']]) || !is_string($node['type'] ?? null) || !SectionSchema::isPersistable($node['type'])) {
                throw new \DomainException('La plantilla contiene un identificador o tipo de nodo inválido.');
            }
            if (isset($node['is_enabled']) && !in_array($node['is_enabled'], [0, 1], true)) {
                throw new \DomainException('La plantilla contiene un estado de publicación inválido.');
            }
            if (isset($node['sort_order']) && (!is_int($node['sort_order']) || $node['sort_order'] < 0
                || $node['sort_order'] > PageCompositionContract::MAX_NODES)) {
                throw new \DomainException('La plantilla contiene un orden de sección inválido.');
            }
            $keys[$node['key']] = $node;
            if (($node['type'] ?? '') === PageCompositionContract::ROW_TYPE) {
                $rows++;
                if (($node['key'] ?? '') !== 'row' || ($node['parent_key'] ?? null) !== null || ($node['parent_slot'] ?? null) !== null) {
                    throw new \DomainException('La fila debe ser la raíz de la plantilla.');
                }
                PageCompositionContract::normalizeSettings((array) ($node['settings'] ?? []));
                continue;
            }
            if (($node['parent_key'] ?? null) !== 'row' || !in_array($node['parent_slot'] ?? null, PageCompositionContract::SLOTS, true)
                || !is_array($node['content'] ?? null) || !is_array($node['settings'] ?? null)) {
                throw new \DomainException('Una sección de la plantilla no tiene su fila o columna válida.');
            }
        }
        if ($rows !== 1 || !isset($keys['row'])) throw new \DomainException('La plantilla requiere una sola fila raíz.');
        $settings = PageCompositionContract::normalizeSettings((array) $keys['row']['settings']);
        foreach ($nodes as $node) {
            if (($node['type'] ?? '') === PageCompositionContract::ROW_TYPE) continue;
            if ($settings['columns'] === 1 && $node['parent_slot'] === 'column_2') {
                throw new \DomainException('La plantilla contiene contenido en una columna desactivada.');
            }
            if ($strictSchema && SectionSchema::isKnown($node['type'])) {
                $this->clipboard->validate(json_encode([
                    'type' => $node['type'], 'content' => $node['content'], 'settings' => $node['settings'],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
        }
    }

    private function preview(array $document): array
    {
        $preview = ['columns' => [[], []], 'settings' => []];
        foreach ($document['nodes'] as $node) {
            if (($node['type'] ?? '') === PageCompositionContract::ROW_TYPE) {
                $preview['settings'] = $node['settings'];
                continue;
            }
            $column = ($node['parent_slot'] ?? '') === 'column_2' ? 1 : 0;
            $definition = SectionSchema::definition((string) $node['type']);
            $preview['columns'][$column][] = [
                'type' => (string) $node['type'],
                'label' => (string) ($definition['label'] ?? $node['type']),
            ];
        }
        if (($preview['settings']['columns'] ?? 2) === 1) $preview['columns'] = [$preview['columns'][0]];
        return $preview;
    }

    private function missingApps(array $document): array
    {
        $missing = [];
        foreach ($document['nodes'] as $node) {
            $type = (string) ($node['type'] ?? '');
            if (SectionSchema::isOpaqueAppType($type) && SectionSchema::definition($type) === null) $missing[$type] = true;
        }
        return array_keys($missing);
    }

    private function missingMedia(array $document): array
    {
        $ids = [];
        foreach ($document['nodes'] as $node) {
            if (($node['type'] ?? '') === PageCompositionContract::ROW_TYPE) continue;
            foreach (SectionMedia::idsFrom([$node['content'] ?? [], $node['settings'] ?? []]) as $id) $ids[$id] = true;
        }
        $ids = array_keys($ids);
        if (!$ids) return [];
        $available = $this->availableMedia($ids);
        return array_values(array_filter($ids, static fn (int $id): bool => !isset($available[$id])));
    }

    private function mediaIdMap(array $document, array $substitutions): array
    {
        $all = [];
        foreach ($document['nodes'] as $node) {
            foreach (SectionMedia::idsFrom([$node['content'] ?? [], $node['settings'] ?? []]) as $id) $all[$id] = true;
        }
        $available = $this->availableMedia(array_keys($all));
        $map = [];
        foreach (array_keys($all) as $id) {
            if (isset($available[$id])) { $map[$id] = $id; continue; }
            $replacement = filter_var($substitutions[(string) $id] ?? $substitutions[$id] ?? null, FILTER_VALIDATE_INT);
            if ($replacement === false || $replacement === null || $replacement < 1) {
                throw new \DomainException('Falta el medio ' . $id . '. Indica un ID sustituto en la plantilla y vuelve a insertar.');
            }
            if (!isset($available[$replacement])) {
                $replacementRows = $this->availableMedia([$replacement]);
                if (!isset($replacementRows[$replacement])) throw new \DomainException('El medio sustituto ' . $replacement . ' no existe o está en la papelera.');
            }
            $map[$id] = $replacement;
        }
        return $map;
    }

    private function availableMedia(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if (!$ids) return [];
        $found = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $marks = implode(',', array_fill(0, count($chunk), '?'));
            $query = $this->pdo->prepare("SELECT id FROM media WHERE id IN ({$marks}) AND deleted_at IS NULL");
            $query->execute($chunk);
            foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $id) $found[(int) $id] = true;
        }
        return $found;
    }

    private function nextDraftId(array $sections): int
    {
        $minimum = 0;
        foreach ($sections as $section) $minimum = min($minimum, (int) ($section['id'] ?? 0));
        return $minimum - 1;
    }

    private function nextOrder(array $sections, ?int $parentId, ?string $slot): int
    {
        $max = -1;
        foreach ($sections as $section) {
            if (!empty($section['deleted_at'])) continue;
            $parent = empty($section['parent_section_id']) ? null : (int) $section['parent_section_id'];
            if ($parent === $parentId && ($section['parent_slot'] ?? null) === $slot) $max = max($max, (int) ($section['sort_order'] ?? -1));
        }
        return $max + 1;
    }

    private function decodeObject(string $json): array
    {
        $data = json_decode($json, true);
        return is_array($data) ? $data : [];
    }
}
