<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use App\Core\SectionSchema;
use App\Services\PageRevisionService;
use DomainException;
use PDO;

final class VisualSectionBatchService
{
    public function __construct(private readonly ?PDO $pdo = null, private readonly ?VisualProposalStore $store = null) {}

    public function apply(array $operations, int $userId, int $proposalId): array
    {
        $byPage = $this->group($operations);
        $versions = [];
        foreach ($byPage as $pageId => $ops) {
            foreach ($ops as $operation) $versions[$pageId] = (int) $operation['source_version'];
        }
        $revisions = new PageRevisionService();
        $store = $this->store ?? new VisualProposalStore($this->pdo);
        $seen = [];
        $historyId = 0;
        $batchPayload = ['schema' => 1, 'proposal_id' => $proposalId, 'operations' => [], 'page_versions' => []];
        $result = $revisions->mutateWorkingBatch($versions, $userId, function (array &$draft, int $pageId) use (&$seen, &$historyId, &$batchPayload, $byPage, $versions, $store, $userId, $proposalId): array {
            $rows = [];
            foreach ($byPage[$pageId] as $operation) {
                $rows[] = $this->applyOperation($draft, $operation);
            }
            $seen[$pageId] = true;
            $batchPayload['operations'] = array_merge($batchPayload['operations'], $rows);
            $batchPayload['page_versions'][$pageId] = $versions[$pageId] + 1;
            if (count($seen) === count($versions)) {
                $historyId = $store->createBatchInCurrentTransaction($userId, $batchPayload);
                $store->finishProposalActionInCurrentTransaction($proposalId, $userId, 'sections');
            }
            return ['operations' => array_column($rows, 'operation_id')];
        }, 'manual');
        if (empty($result['ok'])) {
            if (!empty($result['conflict'])) throw new DomainException('Una de las páginas cambió desde la propuesta. El lote no se aplicó.');
            throw new DomainException($result['message'] ?? 'No se pudo guardar el lote completo.');
        }
        if (!$historyId) throw new DomainException('No se pudo crear el punto de reversión del lote.');
        return ['ok' => true, 'batch_id' => $historyId, 'versions' => $result['versions'], 'operations' => $result['values']];
    }

    public function restore(array $batch, int $userId, int $batchId): array
    {
        if (($batch['schema'] ?? null) !== 1 || !is_array($batch['operations'] ?? null) || !$batch['operations']) {
            throw new DomainException('La instantánea del lote no es válida.');
        }
        $byPage = [];
        foreach ($batch['operations'] as $operation) {
            $pageId = (int) ($operation['page_id'] ?? 0);
            if ($pageId < 1) throw new DomainException('La instantánea contiene una página inválida.');
            $byPage[$pageId][] = $operation;
        }
        $revisions = new PageRevisionService();
        $versions = [];
        foreach (array_keys($byPage) as $pageId) $versions[$pageId] = $revisions->version($pageId);
        $seen = [];
        $result = $revisions->mutateWorkingBatch($versions, $userId, function (array &$draft, int $pageId) use ($byPage, $versions, &$seen, $batchId, $userId): array {
            $operations = $byPage[$pageId];
            foreach (array_reverse($operations) as $operation) $this->restoreOperation($draft, $operation);
            $seen[$pageId] = true;
            if (count($seen) === count($versions)) {
                ($this->store ?? new VisualProposalStore($this->pdo))->finishBatchRestoreInCurrentTransaction($batchId, $userId);
            }
            return ['restored_operations' => count($operations)];
        }, 'restore');
        if (empty($result['ok'])) {
            if (!empty($result['conflict'])) throw new DomainException('La página cambió mientras se recuperaba el lote. No se aplicó ninguna reversión.');
            throw new DomainException($result['message'] ?? 'No se pudo recuperar el lote completo.');
        }
        return ['ok' => true, 'versions' => $result['versions']];
    }

    private function applyOperation(array &$draft, array $operation): array
    {
        $validated = (new VisualProposalValidator())->validateOperation($operation);
        $type = (string) $operation['type'];
        $pageId = (int) $operation['page_id'];
        if (($operation['kind'] ?? '') === 'update') {
            $index = $this->sectionIndex($draft, (int) $operation['section_id']);
            $section = &$draft['sections'][$index];
            if (!empty($section['deleted_at']) || !empty($section['reusable_id']) || (string) $section['type'] !== $type) {
                throw new DomainException('La sección cambió, fue eliminada o está vinculada a una sección global.');
            }
            $currentContent = $this->decode($section['content_json'] ?? '{}');
            $currentSettings = $this->decode($section['settings_json'] ?? '{}');
            foreach ((array) $operation['before_content'] as $field => $value) {
                if (($currentContent[$field] ?? null) !== $value) throw new DomainException('Una sección cambió desde la propuesta. El lote no se aplicó.');
            }
            foreach ((array) $operation['before_settings'] as $field => $value) {
                if (($currentSettings[$field] ?? null) !== $value) throw new DomainException('Los ajustes de una sección cambiaron desde la propuesta.');
            }
            $mergedContent = array_replace($currentContent, $validated['content']);
            $mergedSettings = array_replace($currentSettings, $validated['settings']);
            [$mergedContent, $mergedSettings, $errors] = SectionSchema::validate($type, $mergedContent, $mergedSettings);
            if ($errors) throw new DomainException('No se pudo validar la sección: ' . reset($errors));
            $section['content_json'] = json_encode($mergedContent, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $section['settings_json'] = json_encode($mergedSettings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            unset($section);
            return [
                'operation_id' => $operation['id'], 'page_id' => $pageId, 'kind' => 'update', 'section_id' => (int) $operation['section_id'],
                'type' => $type, 'before_content' => $operation['before_content'], 'after_content' => array_intersect_key($mergedContent, array_flip(array_keys($validated['content']))),
                'before_settings' => $operation['before_settings'], 'after_settings' => array_intersect_key($mergedSettings, array_flip(array_keys($validated['settings']))),
            ];
        }

        $definition = SectionSchema::definition($type);
        if (!$definition || !SectionSchema::isOffered($type)) throw new DomainException('La sección dejó de estar registrada.');
        $defaults = SectionSchema::appDefaultContent($type);
        $content = array_replace($defaults, $validated['content']);
        $settings = $validated['settings'];
        $appVersion = SectionSchema::appSchemaVersion($type);
        if ($appVersion !== null) $settings['_app_schema_version'] = $appVersion;
        [$content, $settings, $errors] = SectionSchema::validate($type, $content, $settings);
        if ($errors) throw new DomainException('La nueva sección no cumple su contrato: ' . reset($errors));
        $minId = min(0, (int) ($draft['last_section_id'] ?? 0));
        $maxOrder = -1;
        foreach ($draft['sections'] as $section) {
            $minId = min($minId, (int) ($section['id'] ?? 0));
            $maxOrder = max($maxOrder, (int) ($section['sort_order'] ?? -1));
        }
        $id = $minId - 1;
        $section = [
            'id' => $id, 'page_id' => $pageId, 'type' => $type, 'is_enabled' => 1,
            'content_json' => json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'settings_json' => json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'sort_order' => $maxOrder + 1, 'deleted_at' => null,
        ];
        $draft['sections'][] = $section;
        $draft['last_section_id'] = $id;
        return [
            'operation_id' => $operation['id'], 'page_id' => $pageId, 'kind' => 'add', 'section_id' => $id,
            'type' => $type, 'before_content' => [], 'after_content' => $content,
            'before_settings' => [], 'after_settings' => $settings,
        ];
    }

    private function restoreOperation(array &$draft, array $operation): void
    {
        $index = $this->sectionIndex($draft, (int) ($operation['section_id'] ?? 0));
        $section = &$draft['sections'][$index];
        if ((string) ($section['type'] ?? '') !== (string) ($operation['type'] ?? '')) throw new DomainException('Una sección del lote cambió de tipo.');
        if (($operation['kind'] ?? '') === 'add') {
            $content = $this->decode($section['content_json'] ?? '{}');
            $settings = $this->decode($section['settings_json'] ?? '{}');
            foreach ((array) ($operation['after_content'] ?? []) as $field => $value) {
                if (($content[$field] ?? null) !== $value) throw new DomainException('Una sección nueva se editó después del lote; no se eliminó para evitar perder cambios.');
            }
            foreach ((array) ($operation['after_settings'] ?? []) as $field => $value) {
                if (($settings[$field] ?? null) !== $value) throw new DomainException('Los ajustes de una sección nueva cambiaron después del lote.');
            }
            $section['deleted_at'] = gmdate('Y-m-d H:i:s');
            unset($section);
            $this->compactOrder($draft);
            return;
        }

        if (!empty($section['deleted_at']) || !empty($section['reusable_id'])) throw new DomainException('Una sección actualizada ya no está disponible para restaurarse.');
        $content = $this->decode($section['content_json'] ?? '{}');
        $settings = $this->decode($section['settings_json'] ?? '{}');
        foreach ((array) ($operation['after_content'] ?? []) as $field => $value) {
            if (($content[$field] ?? null) !== $value) throw new DomainException('El contenido cambió después del lote; la reversión completa se detuvo.');
        }
        foreach ((array) ($operation['after_settings'] ?? []) as $field => $value) {
            if (($settings[$field] ?? null) !== $value) throw new DomainException('Los ajustes cambiaron después del lote; la reversión completa se detuvo.');
        }
        $content = array_replace($content, (array) ($operation['before_content'] ?? []));
        $settings = array_replace($settings, (array) ($operation['before_settings'] ?? []));
        [$content, $settings, $errors] = SectionSchema::validate((string) $operation['type'], $content, $settings);
        if ($errors) throw new DomainException('El estado anterior ya no es compatible: ' . reset($errors));
        $section['content_json'] = json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $section['settings_json'] = json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        unset($section);
    }

    private function group(array $operations): array
    {
        $byPage = [];
        foreach ($operations as $operation) {
            if (!is_array($operation) || !is_string($operation['id'] ?? null)) throw new DomainException('La operación del lote no es válida.');
            $this->validateVersionedOperation($operation);
            $byPage[(int) $operation['page_id']][] = $operation;
        }
        if (!$byPage || count($byPage) > 3) throw new DomainException('El lote debe afectar entre una y tres páginas.');
        ksort($byPage, SORT_NUMERIC);
        return $byPage;
    }

    private function validateVersionedOperation(array $operation): void
    {
        foreach (['page_id', 'source_version'] as $field) {
            if (filter_var($operation[$field] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                throw new DomainException('La operación no tiene una versión de origen válida.');
            }
        }
        (new VisualProposalValidator())->validateOperation($operation);
    }

    private function sectionIndex(array $draft, int $sectionId): int
    {
        foreach ($draft['sections'] ?? [] as $index => $section) {
            if ((int) ($section['id'] ?? 0) === $sectionId) return $index;
        }
        throw new DomainException('La sección seleccionada ya no existe en el borrador.');
    }

    private function compactOrder(array &$draft): void
    {
        $rows = [];
        foreach ($draft['sections'] ?? [] as $index => $section) {
            if (empty($section['deleted_at'])) $rows[] = ['index' => $index, 'sort_order' => (int) ($section['sort_order'] ?? 0), 'id' => (int) ($section['id'] ?? 0)];
        }
        usort($rows, static fn (array $a, array $b): int => [$a['sort_order'], $a['id']] <=> [$b['sort_order'], $b['id']]);
        foreach ($rows as $order => $row) $draft['sections'][$row['index']]['sort_order'] = $order;
    }

    private function decode(mixed $json): array
    {
        $data = is_string($json) ? json_decode($json, true) : null;
        return is_array($data) ? $data : [];
    }
}
